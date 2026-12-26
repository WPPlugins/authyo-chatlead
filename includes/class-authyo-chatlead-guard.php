<?php
/**
 * Protects the public functions against scripts, without a limit for the whole site.
 *
 * Every visitor is counted on their own. A visitor is known by a pass: the browser
 * gets a signed text and solves a small calculation with it. Without a pass (old
 * page in a cache, calculation not possible) the network address is counted.
 *
 * @since      1.0.7
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_ChatLead_Guard {

    /**
     * How often one visitor can do something: times, minutes, and times for all visitors
     * with a pass who share one network address (an office or a mobile network).
     */
    const LIMITS = array(
        'ai_chat'     => array( 20, 5, 300 ),
        'send_otp'    => array( 5, 10, 20 ),
        'verify_otp'  => array( 10, 10, 60 ),
        'submit_lead' => array( 5, 10, 50 ),
        'ai_log'      => array( 30, 5, 600 ),
        'ai_rate'     => array( 10, 5, 100 ),
    );

    /**
     * What costs the owner money, and from how many times an hour it can be unusual.
     */
    const PAID = array(
        'ai_chat'  => 300,
        'send_otp' => 60,
    );

    const PASS_SECONDS = 3600;

    /**
     * Register the route that gives the browser its calculation.
     */
    public static function register_routes() {
        register_rest_route( 'authyo-chatlead/v1', '/visitor-check', array(
            'methods'             => 'POST',
            'callback'            => array( __CLASS__, 'new_check' ),
            'permission_callback' => '__return_true',
        ) );
    }

    /**
     * Whether the visitor may do this now. Counts the attempt.
     *
     * @param string          $action  Key of LIMITS.
     * @param WP_REST_Request $request The request, with the pass in authyo_pass.
     * @return true|WP_Error
     */
    public static function check( $action, $request ) {
        list( $max, $minutes, $network_max ) = self::LIMITS[ $action ];
        $key     = 'authyo_rl_' . $action . '_';
        $network = md5( self::get_network( Authyo_AI_Utils::get_visitor_ip() ) );
        $pass    = self::read_pass( $request->get_param( 'authyo_pass' ) );

        if ( $pass ) {
            $allowed = Authyo_AI_Utils::hit_limit( $key . 'p_' . $pass, $max, $minutes );
            if ( $allowed === true ) {
                $allowed = Authyo_AI_Utils::hit_limit( $key . 'n_' . $network, $network_max, $minutes );
            }
        } elseif ( isset( self::PAID[ $action ] ) && self::is_unusual( $action ) ) {
            // The chat script gets a pass and asks again by itself
            return new WP_Error( 'check_needed', __( 'Please reload the page and try again.', 'authyo-chatlead' ), array( 'status' => 403 ) );
        } else {
            $allowed = Authyo_AI_Utils::hit_limit( $key . $network, $max, $minutes );
        }

        if ( $allowed === true && isset( self::PAID[ $action ] ) ) {
            self::count_use( $action );
        }
        return $allowed;
    }

    /**
     * The part of an address that belongs to one connection: all of an IPv4 address, but
     * only the first half of an IPv6 address, because one connection has the whole second half.
     *
     * @param string $ip IP address, or 'unknown'.
     * @return string
     */
    public static function get_network( $ip ) {
        $bytes = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
        if ( $bytes === false || strlen( $bytes ) !== 16 ) {
            return $ip;
        }
        if ( substr( $bytes, 0, 12 ) === str_repeat( "\0", 10 ) . "\xff\xff" ) {
            return inet_ntop( substr( $bytes, 12 ) ); // An IPv4 address written as IPv6
        }
        return inet_ntop( substr( $bytes, 0, 8 ) . str_repeat( "\0", 8 ) );
    }

    // --- Pass ---

    /**
     * Give the browser a text to calculate with. The more passes one network asks for, the longer it takes.
     *
     * @return WP_REST_Response|WP_Error
     */
    public static function new_check() {
        $key   = 'authyo_rl_check_' . md5( self::get_network( Authyo_AI_Utils::get_visitor_ip() ) );
        $count = Authyo_AI_Utils::hit_limit( $key, 500, 10, true );
        if ( is_wp_error( $count ) ) {
            return $count;
        }
        $bits  = 12 + min( 6, intdiv( $count, 25 ) ) + ( self::is_unusual( 'ai_chat' ) || self::is_unusual( 'send_otp' ) ? 2 : 0 );
        $check = bin2hex( random_bytes( 12 ) ) . '.' . ( time() + self::PASS_SECONDS + 300 ) . '.' . $bits;

        return rest_ensure_response( array(
            'success' => true,
            'check'   => $check . '.' . self::sign( $check ),
            'bits'    => $bits,
            'seconds' => self::PASS_SECONDS,
        ) );
    }

    private static function sign( $check ) {
        return substr( hash_hmac( 'sha256', 'authyo_pass|' . $check, wp_salt( 'nonce' ) ), 0, 32 );
    }

    /**
     * Check a pass: random.expires.bits.signature.answer
     *
     * @param mixed $pass Text from the browser.
     * @return string Id of the pass, or '' if it is not valid.
     */
    public static function read_pass( $pass ) {
        if ( ! is_string( $pass ) || ! preg_match( '/^(([0-9a-f]{24})\.(\d{10,12})\.(\d{1,2}))\.([0-9a-f]{32})\.(\d{1,12})$/', $pass, $part ) ) {
            return '';
        }
        if ( (int) $part[3] < time() || ! hash_equals( self::sign( $part[1] ), $part[5] ) ) {
            return '';
        }
        // The answer is right when the hash starts with enough zero bits
        $start = hexdec( substr( hash( 'sha256', $part[1] . '.' . $part[5] . ':' . $part[6] ), 0, 8 ) );
        return $start < pow( 2, 32 - (int) $part[4] ) ? $part[2] : '';
    }

    // --- Unusual use ---

    /**
     * Count the use of this hour, and learn what is usual on this site.
     */
    private static function count_use( $action ) {
        $lock = Authyo_AI_Utils::lock( 'authyo_chatlead_use' );
        wp_cache_delete( 'authyo_chatlead_use', 'options' ); // Another request may have counted since
        $use  = self::get_use( $action );
        $use['count']++;
        $all            = get_option( 'authyo_chatlead_use', array() );
        $all            = is_array( $all ) ? $all : array();
        $all[ $action ] = $use;
        if ( $use['count'] > self::get_unusual_number( $action, $use ) ) {
            $all[ $action ]['noticed'] = array( time(), $use['count'] );
        }
        update_option( 'authyo_chatlead_use', $all, false );
        Authyo_AI_Utils::unlock( $lock );
    }

    /**
     * @return array hour, count in this hour, usual (average of the hours with use), noticed (time, count) if ever.
     */
    private static function get_use( $action ) {
        $all  = get_option( 'authyo_chatlead_use', array() );
        $hour = (int) floor( time() / HOUR_IN_SECONDS );
        $use  = isset( $all[ $action ] ) && is_array( $all[ $action ] ) ? $all[ $action ] : array();
        $use += array( 'hour' => $hour, 'count' => 0, 'usual' => 0 );
        if ( $use['hour'] !== $hour ) {
            // An unusual hour counts only a little, so an attack does not become normal
            $use['usual'] = round( $use['usual'] * 0.9 + min( $use['count'], self::get_unusual_number( $action, $use ) ) * 0.1, 2 );
            $use['hour']  = $hour;
            $use['count'] = 0;
        }
        return $use;
    }

    private static function get_unusual_number( $action, $use ) {
        return max( self::PAID[ $action ], 10 * $use['usual'] );
    }

    /**
     * Much more than usual in this hour? Nothing is blocked then: visitors only need a pass.
     *
     * @param string $action Key of PAID.
     * @return bool
     */
    public static function is_unusual( $action ) {
        $use = self::get_use( $action );
        return $use['count'] > self::get_unusual_number( $action, $use );
    }

    /**
     * Unusual use of the last three days, for a note to the owner.
     *
     * @return array action => array( time, count in one hour )
     */
    public static function get_noticed() {
        $found = array();
        foreach ( (array) get_option( 'authyo_chatlead_use', array() ) as $action => $use ) {
            if ( isset( self::PAID[ $action ], $use['noticed'][1] ) && $use['noticed'][0] > time() - 3 * DAY_IN_SECONDS ) {
                $found[ $action ] = $use['noticed'];
            }
        }
        return $found;
    }

    // --- Countries ---

    /**
     * Clean the list of dial codes that can get a code by phone.
     *
     * @param mixed $value Text from the form, such as "+91, 44".
     * @return string Such as "+91, +44"; '' for all countries.
     */
    public static function sanitize_countries( $value ) {
        preg_match_all( '/\d{1,4}/', is_string( $value ) ? $value : '', $codes );
        return implode( ', ', array_map( function ( $code ) {
            return '+' . $code;
        }, array_unique( $codes[0] ) ) );
    }

    /**
     * @param string $phone Full phone number with country code.
     * @return bool
     */
    public static function is_country_allowed( $phone ) {
        preg_match_all( '/\d+/', (string) get_option( 'authyo_chatlead_otp_countries', '' ), $codes );
        foreach ( $codes[0] as $code ) {
            if ( strpos( ltrim( $phone, '+' ), $code ) === 0 ) {
                return true;
            }
        }
        return ! $codes[0];
    }
}

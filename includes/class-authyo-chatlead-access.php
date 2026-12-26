<?php
/**
 * Who can see the leads. Administrators always can; other roles when the owner allows it.
 *
 * Nothing is written to the roles of the site, so nothing stays behind when the plugin is deleted.
 *
 * @since      1.0.7
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_ChatLead_Access {

    /**
     * The right to read, change, download and delete leads. A plugin for roles can also give it directly.
     */
    const CAP = 'authyo_chatlead_manage_leads';

    const OPTION = 'authyo_chatlead_lead_roles';

    /**
     * Give the right to the users who have it.
     *
     * @param bool[]   $all  Rights of the user.
     * @param string[] $caps Rights that are asked for.
     * @param array    $args What is asked (not used).
     * @param WP_User  $user The user.
     * @return bool[]
     */
    public static function add_right( $all, $caps, $args, $user ) {
        if ( in_array( self::CAP, $caps, true )
            && ( ! empty( $all['manage_options'] ) || array_intersect( (array) $user->roles, self::sanitize_roles( get_option( self::OPTION ) ) ) ) ) {
            $all[ self::CAP ] = true;
        }
        return $all;
    }

    /**
     * Roles the owner can choose. Not the ones that anybody gets who registers on the site.
     *
     * @return string[] Role => name.
     */
    public static function get_possible_roles() {
        $roles = array();
        foreach ( wp_roles()->roles as $slug => $role ) {
            if ( empty( $role['capabilities']['manage_options'] ) && ! in_array( $slug, array( 'subscriber', 'customer', get_option( 'default_role' ) ), true ) ) {
                $roles[ $slug ] = translate_user_role( $role['name'] );
            }
        }
        return $roles;
    }

    /**
     * @param mixed $value Roles from the form or the database.
     * @return string[]
     */
    public static function sanitize_roles( $value ) {
        return array_values( array_intersect( array_keys( self::get_possible_roles() ), is_array( $value ) ? $value : array() ) );
    }
}

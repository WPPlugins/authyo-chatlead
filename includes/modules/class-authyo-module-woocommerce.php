<?php
/**
 * WooCommerce Integration Module.
 *
 * Auto-indexes WooCommerce products into the AI knowledge base.
 *
 * @since      1.0.5
 * @package    Authyo_ChatLead
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Module_WooCommerce {

    public function init( $loader ) {
        // Only load if WooCommerce is active
        if ( ! class_exists( 'WooCommerce' ) ) {
            return;
        }

        $loader->add_action( 'admin_init', $this, 'register_settings' );
        $loader->add_action( 'save_post_product', $this, 'on_product_save', 10, 2 );
        $loader->add_action( 'before_delete_post', $this, 'on_product_delete' );
        $loader->add_action( 'rest_api_init', $this, 'register_routes' );
    }

    public function register_settings() {
        register_setting( 'authyo-chatlead-ai', 'authyo_ai_woo_auto_sync', array(
            'sanitize_callback' => 'rest_sanitize_boolean',
        ) );
        register_setting( 'authyo-chatlead-ai', 'authyo_ai_woo_fields', array(
            'sanitize_callback' => array( $this, 'sanitize_fields' ),
        ) );
    }

    public function sanitize_fields( $value ) {
        if ( ! is_array( $value ) ) {
            return array( 'title', 'description', 'price' );
        }
        $allowed = array( 'title', 'description', 'short_description', 'price', 'sku', 'categories', 'attributes' );
        return array_intersect( $value, $allowed );
    }

    /**
     * Register REST routes for bulk indexing.
     */
    public function register_routes() {
        register_rest_route( 'authyo-chatlead/v1/ai', '/woo/index-all', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'bulk_index' ),
            'permission_callback' => array( $this, 'check_admin' ),
        ) );

        register_rest_route( 'authyo-chatlead/v1/ai', '/woo/stats', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_stats' ),
            'permission_callback' => array( $this, 'check_admin' ),
        ) );
    }

    /**
     * Admin permission check with nonce verification.
     *
     * @param WP_REST_Request $request The request.
     * @return bool|WP_Error
     */
    public function check_admin( $request ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return false;
        }
        $nonce = $request->get_header( 'X-WP-Nonce' );
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return new WP_Error( 'rest_forbidden', __( 'Nonce verification failed.', 'authyo-chatlead' ), array( 'status' => 403 ) );
        }
        return true;
    }

    /**
     * Auto-index a product when it is saved/updated.
     *
     * @param int     $post_id The product post ID.
     * @param WP_Post $post    The post object.
     */
    public function on_product_save( $post_id, $post ) {
        if ( ! get_option( 'authyo_ai_woo_auto_sync', false ) ) {
            return;
        }

        if ( $post->post_status !== 'publish' ) {
            return;
        }

        $this->index_product( $post_id );
    }

    /**
     * Remove product from KB when deleted.
     *
     * @param int $post_id The post ID.
     */
    public function on_product_delete( $post_id ) {
        if ( get_post_type( $post_id ) !== 'product' ) {
            return;
        }

        $kb = new Authyo_AI_Knowledge_Base();
        $sources = $kb->get_sources();

        foreach ( $sources as $source ) {
            if ( $source['source_type'] === 'woocommerce' && $source['source_ref'] === (string) $post_id ) {
                $kb->delete_source( $source['source_id'] );
                break;
            }
        }
    }

    /**
     * Index a single product into the KB.
     *
     * @param int $product_id The product ID.
     * @return int|WP_Error Chunks created or error.
     */
    public function index_product( $product_id ) {
        $product = wc_get_product( $product_id );
        if ( ! $product ) {
            return new WP_Error( 'invalid_product', __( 'Product not found.', 'authyo-chatlead' ) );
        }

        $fields = get_option( 'authyo_ai_woo_fields', array( 'title', 'description', 'price' ) );
        $content = $this->extract_product_content( $product, $fields );

        if ( empty( trim( $content ) ) ) {
            return 0;
        }

        // Delete existing KB entries for this product first
        $kb = new Authyo_AI_Knowledge_Base();
        $sources = $kb->get_sources();
        foreach ( $sources as $source ) {
            if ( $source['source_type'] === 'woocommerce' && $source['source_ref'] === (string) $product_id ) {
                $kb->delete_source( $source['source_id'] );
                break;
            }
        }

        // Store the product content
        global $wpdb;
        $table     = $wpdb->prefix . 'authyo_ai_knowledge_base';
        $source_id = wp_generate_uuid4();
        $title     = $product->get_name();
        $chunks    = $this->chunk_content( $content );

        $count = 0;
        foreach ( $chunks as $index => $chunk_text ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $result = $wpdb->insert( $table, array(
                'source_id'    => $source_id,
                'source_type'  => 'woocommerce',
                'source_title' => sanitize_text_field( $title ),
                'source_ref'   => (string) $product_id,
                'chunk_index'  => $index,
                'content'      => $chunk_text,
                'word_count'   => str_word_count( $chunk_text ),
                'created_at'   => current_time( 'mysql' ),
            ), array( '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s' ) );

            if ( $result !== false ) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Extract product content based on selected fields.
     *
     * @param WC_Product $product The product.
     * @param array      $fields  Fields to include.
     * @return string
     */
    private function extract_product_content( $product, $fields ) {
        $parts = array();

        if ( in_array( 'title', $fields, true ) ) {
            $parts[] = 'Product: ' . $product->get_name();
        }

        if ( in_array( 'price', $fields, true ) ) {
            $price = $product->get_price();
            $regular = $product->get_regular_price();
            $sale = $product->get_sale_price();
            $currency = get_woocommerce_currency_symbol();

            if ( $sale ) {
                $parts[] = 'Price: ' . $currency . $sale . ' (was ' . $currency . $regular . ')';
            } elseif ( $price ) {
                $parts[] = 'Price: ' . $currency . $price;
            }
        }

        if ( in_array( 'sku', $fields, true ) && $product->get_sku() ) {
            $parts[] = 'SKU: ' . $product->get_sku();
        }

        if ( in_array( 'short_description', $fields, true ) ) {
            $short = wp_strip_all_tags( $product->get_short_description() );
            if ( ! empty( $short ) ) {
                $parts[] = $short;
            }
        }

        if ( in_array( 'description', $fields, true ) ) {
            $desc = wp_strip_all_tags( $product->get_description() );
            if ( ! empty( $desc ) ) {
                $parts[] = $desc;
            }
        }

        if ( in_array( 'categories', $fields, true ) ) {
            $cats = wc_get_product_category_list( $product->get_id(), ', ' );
            if ( $cats ) {
                $parts[] = 'Categories: ' . wp_strip_all_tags( $cats );
            }
        }

        if ( in_array( 'attributes', $fields, true ) ) {
            $attrs = $product->get_attributes();
            if ( ! empty( $attrs ) ) {
                foreach ( $attrs as $attr ) {
                    if ( is_a( $attr, 'WC_Product_Attribute' ) ) {
                        $name = wc_attribute_label( $attr->get_name() );
                        $values = $attr->is_taxonomy()
                            ? implode( ', ', wc_get_product_terms( $product->get_id(), $attr->get_name(), array( 'fields' => 'names' ) ) )
                            : implode( ', ', $attr->get_options() );
                        $parts[] = $name . ': ' . $values;
                    }
                }
            }
        }

        $parts[] = 'URL: ' . get_permalink( $product->get_id() );

        return implode( "\n", $parts );
    }

    /**
     * Simple content chunking.
     */
    private function chunk_content( $content ) {
        $max_chunk = 800;
        if ( mb_strlen( $content ) <= $max_chunk ) {
            return array( $content );
        }

        $chunks = array();
        $position = 0;
        while ( $position < mb_strlen( $content ) ) {
            $chunk = mb_substr( $content, $position, $max_chunk );
            $chunks[] = trim( $chunk );
            $position += $max_chunk - 100; // 100 char overlap
        }
        return array_filter( $chunks );
    }

    /**
     * Bulk index all published products.
     *
     * @return WP_REST_Response
     */
    public function bulk_index() {
        $args = array(
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        );

        $product_ids = get_posts( $args );
        $indexed = 0;
        $failed = 0;

        foreach ( $product_ids as $id ) {
            $result = $this->index_product( $id );
            if ( is_wp_error( $result ) || $result === 0 ) {
                $failed++;
            } else {
                $indexed++;
            }
        }

        return rest_ensure_response( array(
            'success'  => true,
            'indexed'  => $indexed,
            'failed'   => $failed,
            'total'    => count( $product_ids ),
            'message'  => sprintf(
                /* translators: 1: indexed count, 2: total count */
                __( '%1$d of %2$d products indexed successfully.', 'authyo-chatlead' ),
                $indexed,
                count( $product_ids )
            ),
        ) );
    }

    /**
     * Get WooCommerce KB stats.
     *
     * @return WP_REST_Response
     */
    public function get_stats() {
        global $wpdb;
        $table = $wpdb->prefix . 'authyo_ai_knowledge_base';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        $stats = $wpdb->get_row(
            "SELECT COUNT(DISTINCT source_id) as products_indexed, COUNT(*) as total_chunks, COALESCE(SUM(word_count), 0) as total_words FROM {$table} WHERE source_type = 'woocommerce'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );

        $total_products = wp_count_posts( 'product' );
        $published = isset( $total_products->publish ) ? $total_products->publish : 0;

        return rest_ensure_response( array(
            'success'          => true,
            'products_indexed' => (int) ( $stats['products_indexed'] ?? 0 ),
            'total_products'   => (int) $published,
            'total_chunks'     => (int) ( $stats['total_chunks'] ?? 0 ),
            'total_words'      => (int) ( $stats['total_words'] ?? 0 ),
        ) );
    }
}

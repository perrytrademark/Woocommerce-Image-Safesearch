<?php
/*
Plugin Name: WooCommerce Image SafeSearch
Description: Uses Google Cloud Vision API to detect and block NSFW images during product image uploads in WooCommerce.
Version: 1.0
Author: George Marnelakis @ ...interbrain
*/

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Main plugin class
class WC_Image_SafeSearch {

    public function __construct() {
        // Add settings menu
        add_action( 'admin_menu', array( $this, 'add_settings_page' ) );

        // Register settings
        add_action( 'admin_init', array( $this, 'register_settings' ) );

        // Hook into the image upload process
        add_filter( 'wp_handle_upload_prefilter', array( $this, 'check_image_for_nsfw' ) );
    }

    // Add settings page under WooCommerce menu
    public function add_settings_page() {
        add_submenu_page(
            'woocommerce',
            'Image SafeSearch Settings',
            'Image SafeSearch',
            'manage_options',
            'wc-image-safesearch-settings',
            array( $this, 'settings_page_content' )
        );
    }

    // Register settings
    public function register_settings() {
        register_setting( 'wc_image_safesearch_settings', 'wc_image_safesearch_api_key' );
    }

    // Settings page content
    public function settings_page_content() {
        ?>
        <div class="wrap">
            <h1>WooCommerce Image SafeSearch Settings</h1>
            <form method="post" action="options.php">
                <?php settings_fields( 'wc_image_safesearch_settings' ); ?>
                <?php do_settings_sections( 'wc_image_safesearch_settings' ); ?>
                <table class="form-table">
                    <tr valign="top">
                        <th scope="row">Google Cloud Vision API Key</th>
                        <td><input type="text" name="wc_image_safesearch_api_key" value="<?php echo esc_attr( get_option('wc_image_safesearch_api_key') ); ?>" style="width: 400px;" /></td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    // Check image for NSFW content
    public function check_image_for_nsfw( $file ) {
        // Only proceed if it's an image
        $image_mime_types = array( 'image/jpg', 'image/jpeg', 'image/png', 'image/gif' );
        if ( in_array( $file['type'], $image_mime_types ) ) {

            // Get the API key from settings
            $api_key = get_option( 'wc_image_safesearch_api_key' );

            if ( empty( $api_key ) ) {
                // API key not set, allow upload but log a notice
                error_log( 'WooCommerce Image SafeSearch: API key not set.' );
                return $file;
            }

            // Get the image contents
            $image_data = file_get_contents( $file['tmp_name'] );
            $base64_image = base64_encode( $image_data );

            // Prepare the request to Google Cloud Vision API
            $url = 'https://vision.googleapis.com/v1/images:annotate?key=' . $api_key;

            $request_body = json_encode( array(
                'requests' => array(
                    array(
                        'image' => array(
                            'content' => $base64_image
                        ),
                        'features' => array(
                            array(
                                'type' => 'SAFE_SEARCH_DETECTION',
                                'maxResults' => 1
                            )
                        )
                    )
                )
            ) );

            // Make the request
            $response = wp_remote_post( $url, array(
                'headers' => array( 'Content-Type' => 'application/json' ),
                'body'    => $request_body,
                'timeout' => 60
            ) );

            if ( is_wp_error( $response ) ) {
                // Handle error in API call
                $file['error'] = 'Error communicating with the image analysis service.';
                return $file;
            } else {
                $body   = wp_remote_retrieve_body( $response );
                $result = json_decode( $body, true );

                if ( isset( $result['responses'][0]['safeSearchAnnotation'] ) ) {
                    $safeSearch = $result['responses'][0]['safeSearchAnnotation'];

                    // Check for explicit content
                    $adult    = $safeSearch['adult'];
                    $violence = $safeSearch['violence'];
                    $racy     = $safeSearch['racy'];
                    $medical  = $safeSearch['medical'];

                    // Levels: VERY_UNLIKELY, UNLIKELY, POSSIBLE, LIKELY, VERY_LIKELY
                    $nsfw_threshold = array( 'POSSIBLE', 'LIKELY', 'VERY_LIKELY' );

                    if (
                        in_array( $adult, $nsfw_threshold ) ||
                        in_array( $violence, $nsfw_threshold ) ||
                        in_array( $racy, $nsfw_threshold ) ||
                        in_array( $medical, $nsfw_threshold )
                    ) {
                        // This image is NSFW, prevent upload
                        $file['error'] = 'Image upload blocked: contains explicit or inappropriate content.';
                        return $file;
                    }
                } else {
                    // API didn't return expected data
                    $file['error'] = 'Error analyzing the image.';
                    return $file;
                }
            }
        }

        return $file;
    }
}

// Initialize the plugin
new WC_Image_SafeSearch();

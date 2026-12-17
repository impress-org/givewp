<?php
/**
 * Give License handler
 *
 * @package     Give
 * @subpackage  Admin/License
 * @copyright   Copyright (c) 2016, GiveWP
 * @license     https://opensource.org/licenses/gpl-license GNU Public License
 * @since       1.0
 */

// Exit if accessed directly.
use Give\Log\Log;
use Give\VendorOverrides\Harbor\Actions\GetFeatureSlugByPluginDirname;
use Give\Vendors\StellarWP\AdminNotices\AdminNotices;

if ( ! defined('ABSPATH') ) {
    exit;
}

if ( ! class_exists('Give_License') ) :

    /**
     * Give_License Class
     *
     * This class simplifies the process of adding license information
     * to new Give add-ons.
     *
     * @since 1.0
     */
    class Give_License
    {

        /**
         * File
         *
         * @access private
         * @since  1.0
         *
         * @var    string
         */
        private $file;

        /**
         * License
         *
         * @access private
         * @since  1.0
         *
         * @var    string
         */
        private $license;

        /**
         * The license bundled with the premium add-on.
         *
         * @since 3.21.0
         *
         * @var string|null
         */
        private $bundled_license;

        /**
         * Item name
         *
         * @access private
         * @since  1.0
         *
         * @var    string
         */
        private $item_name;

        /**
         * Item ID
         *
         * @access private
         * @since  2.2.4
         *
         * @var    int
         */
        private $item_id;

        /**
         * License Information object.
         *
         * @access private
         * @since  1.7
         *
         * @var    object
         */
        private $license_data;

        /**
         * Item shortname
         *
         * @access private
         * @since  1.0
         *
         * @var    string
         */
        private $item_shortname;

        /**
         * Version
         *
         * @access private
         * @since  1.0
         *
         * @var    string
         */
        private $version;

        /**
         * Author
         *
         * @access private
         * @since  1.0
         *
         * @var    string
         */
        private $author;

        /**
         * Plugin basename (as provided by plugin_basename() function)
         *
         * @var string
         */
        private $plugin_basename;

        /**
         * Plugin directory name
         *
         * @access private
         * @since  2.5.0
         *
         * @var    string
         */
        private $plugin_dirname;

        /**
         * Website URL
         *
         * @access private
         * @since  1.0
         *
         * @var    string
         */
        private static $site_url = 'https://givewp.com/';

        /**
         * API URL
         *
         * @access private
         * @since  1.0
         *
         * @var    string
         */
        private static $api_url = 'https://givewp.com/edd-sl-api/';

        /**
         * array of licensed addons
         *
         * @since 3.21.0 store the Give_License instances, not just the plugin basenames
         * @since  2.1.4
         * @access private
         *
         * @var    Give_License[]
         */
        private static $licensed_addons = [];

        /**
         * Account URL
         *
         * @access private
         * @since  1.7
         *
         * @var null|string
         */
        private static $account_url = 'http://docs.givewp.com/settings-account';

        /**
         * Downloads URL
         *
         * @access private
         * @since  2.5.0
         *
         * @var null|string
         */
        private static $downloads_url = 'http://docs.givewp.com/settings-downloads';

        /**
         * Checkout URL
         *
         * @access private
         * @since  1.7
         *
         * @var null|string
         */
        private static $checkout_url = 'https://givewp.com/checkout/';

        /**
         * Class Constructor
         *
         * Set up the Give License Class.
         *
         * @access public
         *
         * @since 4.21.1 read only the legacy license, so add-ons constructing this on plugins_loaded no longer load translations before init.
         * @since 3.17.2 removed unused auto_updater_obj property assignment
         * @since  1.0
         *
         * @param string $_file
         * @param string $_item_name
         * @param string $_version
         * @param string $_author
         * @param string $_optname
         * @param string $_api_url
		 * @param string $_checkout_url
         * @param string $_account_url
		 * @param int    $_item_id
		 *
         * @since 3.21.0 adds plugin_basename property
		 */
		public function __construct(
			$_file,
			$_item_name,
			$_version,
			$_author,
			$_optname = null,
			$_api_url = null,
			$_checkout_url = null,
			$_account_url = null,
			$_item_id = null
		) {

			// Only load in wp-admin.
			if ( ! is_admin() ) {
				return;
			}

			if ( is_numeric( $_item_id ) ) {
				$this->item_id = absint( $_item_id );
			}

			$this->file             = $_file;
			$this->item_name        = $_item_name;
            $this->plugin_basename = plugin_basename($this->file);
			$this->plugin_dirname   = dirname( plugin_basename( $this->file ) );
			$this->item_shortname   = self::get_short_name( $this->item_name );
			$this->license_data     = self::get_legacy_license_by_plugin_dirname( $this->plugin_dirname );
			$this->version          = $_version;
			$this->license          = ! empty( $this->license_data['license_key'] ) ? $this->license_data['license_key'] : '';
            $this->bundled_license = self::get_bundled_license($this->file);
			$this->author           = $_author;
			self::$api_url          = is_null( $_api_url ) ? self::$api_url : $_api_url;
			self::$checkout_url     = is_null( $_checkout_url ) ? self::$checkout_url : $_checkout_url;
			self::$account_url      = is_null( $_account_url ) ? self::$account_url : $_account_url;

			// Add plugin to registered licenses list.
            array_push(self::$licensed_addons, $this);
		}

		/**
		 * Get plugin shortname
		 *
		 * @param $plugin_name
		 *
		 * @return string
		 * @since  2.1.0
		 * @access public
		 */
		public static function get_short_name( $plugin_name ) {
			$plugin_name = trim( str_replace( 'Give - ', '', $plugin_name ) );
			$plugin_name = 'give_' . preg_replace( '/[^a-zA-Z0-9_\s]/', '', str_replace( ' ', '_', strtolower( $plugin_name ) ) );

			return $plugin_name;
		}

        /**
         * Checks to see if the license was bundled with the add-on and if so, returns it. This is meant to be a
         * convenience, so any errors are ignored and the user can still manually enter their license key.
         *
         * @since 3.21.0
         */
        public static function get_bundled_license(string $plugin_file): ?string
        {
            $license   = null;
            $file_path = plugin_dir_path($plugin_file) . 'PLUGIN_LICENSE.php';
            if (is_readable($file_path)) {
                $license = include $file_path;
            }

            return $license ?: null;
        }

        /**
         * This sorts through all the registered add-ons and checks to see if any of them have bundled licenses, but
         * aren't set up with a license key. If so, it will attempt to activate the license key for them.
         *
         * It's likely that many add-ons will have the same license key which is a plan, so the license key will only be
         * activated once for all add-ons using it.
         *
         * If any sort of error occurs, an admin notice will be shown to the user providing the error and instructions
         * to manually activate the license key.
         *
         * Note: much of this code is taken directly from give_get_license_info_handler()
         *
         * @since 3.21.0
         */
        public static function activate_bundled_licenses(): void
        {
            $unactivated_bundled_licenses = [];
            foreach (self::$licensed_addons as $addon) {
                if ($addon->bundled_license && empty($addon->license)) {
                    // Store a unique associative array where the key is the license key and the value is an array of
                    // addons using that license
                    if ( ! isset($unactivated_bundled_licenses[$addon->bundled_license])) {
                        $unactivated_bundled_licenses[$addon->bundled_license] = [];
                    }

                    $unactivated_bundled_licenses[$addon->bundled_license][] = $addon;
                }
            }

            if (empty($unactivated_bundled_licenses)) {
                return;
            }

            $show_failed_activation_notice = static function ($license_key, $reason) {
                AdminNotices::show(
                    "license-bundle-activation-error-$license_key",
                    "An error occurred while attempting to activate license <code>$license_key</code>. $reason. Please activate the license manually."
                )->autoParagraph()->asError()->dismissible();
            };

            foreach ($unactivated_bundled_licenses as $license => $addons) {
                $check_license_res = self::request_license_api(
                    [
                        'edd_action' => 'check_license',
                        'license'    => $license,
                    ],
                    true
                );
                $is_plan_license   = ! empty($check_license_res['is_all_access_pass']);

                if (is_wp_error($check_license_res)) {
                    $show_failed_activation_notice($license, $check_license_res->get_error_message());
                    continue;
                }

                if ( ! $check_license_res['success']) {
                    $reason = $check_license_res['error'] ?? 'The licensing server was unreachable';
                    $show_failed_activation_notice( $license, $reason );
                    continue;
                }

                if ( ! $is_plan_license) {
                    if (count($addons) > 1) {
                        $show_failed_activation_notice(
                            $license,
                            'A single add-on license cannot be used for multiple add-ons'
                        );
                        continue;
                    }

                    if ($check_license_res['plugin_slug'] !== $addons[0]->plugin_dirname) {
                        $show_failed_activation_notice(
                            $license,
                            'The license is not valid for this add-on'
                        );
                        continue;
                    }
                }

                $activate_license_res = self::request_license_api(
                    [
                        'edd_action' => 'activate_license',
                        'item_name'  => $check_license_res['item_name'],
                        'license'    => $license,
                    ],
                    true
                );

                if (is_wp_error($activate_license_res)) {
                    $show_failed_activation_notice($license, $activate_license_res->get_error_message());
                    continue;
                }

                $check_license_res['license']          = $activate_license_res['license'];
                $check_license_res['site_count']       = $activate_license_res['site_count'];
                $check_license_res['activations_left'] = $activate_license_res['activations_left'];
                $licenses                              = get_option('give_licenses', []);

                if ($is_plan_license) {
                    $addonSlugs = self::getAddonSlugsFromAllAccessPassLicense($check_license_res);
                    foreach ($licenses as $license_key => $data) {
                        if (in_array($data['plugin_slug'], $addonSlugs, true) || ! empty($data['is_all_access_pass'])) {
                            unset($licenses[$license_key]);
                        }
                    }
                }

                $licenses[$check_license_res['license_key']] = $check_license_res;
                update_option('give_licenses', $licenses);
            }

            // Have WordPress check for updates
            give_refresh_licenses();
        }

        /**
		 * Activate License
		 *
		 * Activate the license key.
		 *
		 * @access public
		 * @return void
		 * @since  1.0
		 */
		public function activate_license() {
		}

		/**
		 * Deactivate License
		 *
		 * Deactivate the license key.
		 *
		 * @access public
		 * @return void
		 * @since  1.0
		 */
		public function deactivate_license() {
		}


		/**
		 * Get license information.
         *
         * @param string $edd_action
         * @param bool $response_in_array
         *
         * @return mixed
         * @deprecated 2.5.0 Use self::request_license_api instead.
         *
         * @since      1.8.9
         * @access     public
         */
        public function get_license_info($edd_action = '', $response_in_array = false)
        {
            if ( empty($edd_action) ) {
                return false;
            }

            give_doing_it_wrong(__FUNCTION__, 'Use self::request_license_api instead from GiveWP 2.5.0');

            // Data to send to the API.
            $api_params = [
                'edd_action' => $edd_action, // never change from "edd_" to "give_"!
                'license'    => $this->license,
                'item_name'  => urlencode($this->item_name),
            ];

            return self::request_license_api($api_params, $response_in_array);
        }

        /**
         * Return licensed addons info
         *
         * Note: note only for internal logic
         *
         * @since 3.21.1 use array_map to safely access the private property
         * @since 3.21.0 plucks the basename for backwards compatibility
         * @since 2.1.4
         * @return string[]
         */
        static function get_licensed_addons(): array
        {
            return array_map( static function ( Give_License $license ) {
                return $license->plugin_basename;
            }, self::$licensed_addons );
        }

        /**
         * Check if license key attached to subscription
         *
         * @since 2.5.0
         *
         * @param string $license_key
         *
         * @return array
         */
        static function is_subscription($license_key = '')
        {
            // Check if current license is part of subscription or not.
            $subscriptions = get_option('give_subscriptions');
            $subscription  = [];

            if ( $subscriptions ) {
                foreach ($subscriptions as $subs) {
                    if ( in_array($license_key, $subs['licenses']) ) {
                        $subscription = $subs;
                        break;
                    }
                }
            }

            return $subscription;
        }

        /**
         * Get license information.
         *
         * @since 4.21.0.2 Verify the TLS certificate of the license server.
         * @since  1.8.9
         * @since 2.18.0 log failed license api request information
         *
         * @param bool $response_in_array
         *
         * @param array $api_params
         *
         * @return array|WP_Error
         */
        public static function request_license_api($api_params = [], $response_in_array = false)
        {
            // Bailout.
            if ( empty($api_params['edd_action']) ) {
                return new WP_Error('give-invalid-edd-action', __('Valid edd_action not defined', 'give'));
            }

            // Data to send to the API.
            $default_api_params = [
                // 'edd_action' => $edd_action, never change from "edd_" to "give_"!
                // 'license'    => $this->license,
                // 'item_name'  => urlencode( $this->item_name ),
                'url' => home_url(),
            ];

            $api_params = wp_parse_args($api_params, $default_api_params);

            // Call the API.
            $response = wp_remote_post(
                self::get_api_url(),
                apply_filters(
                    'give_request_license_api_args',
                    [
                        'timeout'   => 15,
                        'body'      => $api_params,
                    ]
                )
            );

            $statusCode = wp_remote_retrieve_response_code($response);
            $body       = json_decode(wp_remote_retrieve_body($response), $response_in_array);

            if ( 200 !== $statusCode ) {
                Log::http(
                    'License Api request failed',
                    [
                        'category'    => 'License',
                        'api url' => self::get_api_url(),
                        'request'     => $api_params,
                        'status code' => $statusCode,
                        'response'    => $response
                    ]
                );
            }

            // Make sure there are no errors.
            if ( is_wp_error($response) ) {
                return $response;
            }

            return $body;
        }

		/**
		 * Get license by plugin dirname
		 *
		 * @param string $plugin_dirname
		 *
		 * @return array
		 *
		 * @since 4.21.1 move the legacy license lookup to get_legacy_license_by_plugin_dirname()
		 * @since 4.19.0 look up Harbor features by catalog slug instead of plugin dirname, and prefer Harbor over an expired or inactive legacy license
         * @since 4.15.0 add support for Harbor unified licenses
		 * @since  2.5.0
		 * @access public
		 */
		public static function get_license_by_plugin_dirname( $plugin_dirname ) {
			$license = self::get_legacy_license_by_plugin_dirname( $plugin_dirname );

			// Fall back to Harbor feature availability when no valid legacy license is found.
			if ( ( empty( $license ) || 'valid' !== $license['license'] ) && lw_harbor_is_feature_available( give( GetFeatureSlugByPluginDirname::class )( $plugin_dirname ) ) ) {
				$license = [ 'license' => 'valid' ];
			}

			return $license;
		}

		/**
		 * Get the legacy license stored for a plugin dirname, without the Harbor fallback.
		 *
		 * Add-ons construct Give_License on plugins_loaded. Resolving Harbor features that early
		 * loads translations before init, so the constructor reads only the stored license.
		 *
		 * @since 4.21.1
		 *
		 * @param string $plugin_dirname
		 *
		 * @return array
		 */
		private static function get_legacy_license_by_plugin_dirname( $plugin_dirname ) {
			$license       = [];
			$give_licenses = get_option( 'give_licenses', [] );

			if ( ! empty( $give_licenses ) ) {
				foreach ( $give_licenses as $give_license ) {

					// Logic to match all access pass license to add-on.
					$compares = $give_license['is_all_access_pass']
						? $give_license['download']

						// Prevent PHP notice if somehow automatic update does not run properly.
						// Because plugin_slug will only define in updated license rest api response.
						: [ [ 'plugin_slug' => ! empty( $give_license['plugin_slug'] ) ? $give_license['plugin_slug'] : '' ] ];

					foreach ( $compares as $compare ) {
						if ( ! empty( $compare['plugin_slug'] ) && $plugin_dirname === $compare['plugin_slug'] ) {
							$license = $give_license;
							break;
						}
					}
				}
			}

			return $license;
		}


		/**
		 * Get checkout url
		 *
		 * @return string|null
		 * @since 2.5.0
		 */
		public static function get_checkout_url() {
			return self::$checkout_url;
		}

		/**
		 * Get account url
		 *
		 * @return string|null
		 * @since 2.5.0
		 */
		public static function get_account_url() {
			return self::$account_url;
		}

		/**
		 * Get downloads url
		 *
		 * @return string|null
		 * @since 2.5.0
		 */
		public static function get_downloads_url() {
			return self::$downloads_url;
		}

		/**
		 * Get account url
		 *
         * @since 3.20.0 allows to override the API URL via constant
		 * @since 2.5.0
		 */
        public static function get_website_url(): ?string
        {
            if (defined('GIVE_SITE_URL')) {
                return GIVE_SITE_URL;
            }

			return self::$site_url;
		}


		/**
		 * Get plugin information by id.
		 * Note: only for internal use
		 *
		 * @param string $plugin_slug
		 *
		 * @return array
		 * @since 2.5.0
		 */
		public static function get_plugin_by_slug( $plugin_slug ) {
			$give_plugins   = give_get_plugins();
			$matching_list  = wp_list_pluck( $give_plugins, 'Dir', 'Path' );
			$is_match_found = array_search( $plugin_slug, $matching_list, true );

			return $is_match_found ? $give_plugins[ $is_match_found ] : [];
		}

		/**
		 * Get plugin information by id.
		 * Note: only for internal use
		 *
		 * @param string $plugin_slug
		 *
		 * @return string
		 * @since 2.5.0
		 */
		public static function build_plugin_name_from_slug( $plugin_slug ) {
			$plugin_name = str_replace( [ '-', 'give ' ], [ ' ', 'Give - ' ], $plugin_slug );

			return ucwords( $plugin_name );
		}

		/**
		 * Render license section
		 *
		 * @return string
		 * @since 4.19.0 list add-ons covered by a Liquid Web license without a valid legacy license key
		 * @since 2.5.0
		 */
		public static function render_licenses_list() {
			$give_plugins           = give_get_plugins( [ 'only_premium_add_ons' => true ] );
			$give_licenses          = get_option( 'give_licenses', [] );
			$licenses_without_addon = $give_licenses;
			$harbor_covered_addons  = [];

			// Get all access pass licenses
			$all_access_pass_licenses   = [];
			$all_access_pass_addon_list = [];
			foreach ( $give_licenses as $key => $give_license ) {
				if ( $give_license['is_all_access_pass'] ) {
					$all_access_pass_licenses[ $key ] = $give_license;

					unset( $licenses_without_addon[ $key ] );

					foreach ( $give_license['download'] as $download ) {
						$all_access_pass_addon_list[] = $download['plugin_slug'];
					}
				}
			}

			$html = [
				'unlicensed'             => '',
				'licensed'               => '',
				'licenses_without_addon' => '',
				'all_access_licensed'    => '',
			];

			if ( ! empty( $give_plugins ) ) {
				foreach ( $give_plugins as $give_plugin ) {
					$addon_license = self::get_license_by_plugin_dirname( $give_plugin['Dir'] );

					// A license without a key comes from a Liquid Web license rather than a legacy GiveWP one.
					$is_covered_by_harbor = $addon_license && empty( $addon_license['license_key'] );

					if ( $is_covered_by_harbor ) {
						$harbor_covered_addons[] = $give_plugin['Dir'];
					} elseif ( in_array( $give_plugin['Dir'], $all_access_pass_addon_list ) ) {
						continue;
					}

					$html_arr_key = 'unlicensed';

					if ( $addon_license ) {
						$html_arr_key = 'licensed';

						// Drop this add-on's legacy keys, including an expired one a Liquid Web license now covers.
						$licenses_without_addon = array_filter(
							$licenses_without_addon,
							static function ( $license ) use ( $give_plugin ) {
								return empty( $license['plugin_slug'] ) || $license['plugin_slug'] !== $give_plugin['Dir'];
							}
						);
					}

					$html[ "{$html_arr_key}" ] .= self::html_by_plugin( $give_plugin );
				}
			}

			if ( ! empty( $all_access_pass_licenses ) ) {
				foreach ( $all_access_pass_licenses as $key => $all_access_pass_license ) {
					// Add-ons a Liquid Web license covers are already listed on their own.
					$all_access_pass_license['download'] = array_filter(
						$all_access_pass_license['download'],
						static function ( $download ) use ( $harbor_covered_addons ) {
							return ! in_array( $download['plugin_slug'], $harbor_covered_addons, true );
						}
					);

					$html['all_access_licensed'] .= self::html_by_license( $all_access_pass_license );
				}
			}

			if ( ! empty( $licenses_without_addon ) ) {
				foreach ( $licenses_without_addon as $key => $license ) {
					if ( in_array( $license['plugin_slug'], $all_access_pass_addon_list ) ) {
						continue;
					}
					$html['licenses_without_addon'] .= self::html_by_license( $license );
				}
			}

			ksort( $html );

			// After sorting order will be all_access_licensed -> licensed ->  unlicensed

			return implode( '', $html );
		}

		/**
		 * Get add-on item html
		 * Note: only for internal use
		 *
		 * @param $plugin
		 *
		 * @return string
		 * @since 4.19.1 Escape output.
		 * @since 4.19.0 show add-ons covered by a Liquid Web license as licensed
		 * @since 2.5.0
		 */
		public static function html_by_plugin( $plugin ) {
			// Bailout.
			if ( empty( $plugin ) ) {
				return '';
			}

			ob_start();
			$license = self::get_license_by_plugin_dirname( $plugin['Dir'] );

			// A license without a key comes from a Liquid Web license rather than a legacy GiveWP one.
			$is_covered_by_harbor = $license && empty( $license['license_key'] );

			$default_plugin = [
				'ChangeLogSlug' => $plugin['Dir'],
				'DownloadURL'   => '',
			];

			if ( false !== strpos( $default_plugin['ChangeLogSlug'], '-gateway' ) ) {
				// We found that each gateway addon does not have `-gateway` in changelog file slug
				$default_plugin['ChangeLogSlug'] = str_replace( '-gateway', '', $default_plugin['ChangeLogSlug'] );
			}

			if ( $license && ! $is_covered_by_harbor ) {
				$license['renew_url']            = self::$checkout_url . "?edd_license_key={$license['license_key']}";
				$default_plugin['ChangeLogSlug'] = $license['readme'];
				$default_plugin['DownloadURL']   = $license['download'];
			}

			$plugin['License'] = $license = wp_parse_args(
				$license,
				[
					'item_name'     => str_replace( 'give-', '', $plugin['Dir'] ),
					'purchase_link' => $plugin['PluginURI'],
				]
			);

			$plugin = wp_parse_args( $plugin, $default_plugin );
			?>
			<div class="give-addon-wrap">
				<div class="give-addon-inner">
					<?php
          // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html_harbor_license_row()/html_license_row() render license activate/deactivate buttons; wp_kses_post() would strip the button elements, and their own values are escaped internally.
          echo $is_covered_by_harbor ? self::html_harbor_license_row() : self::html_license_row( $license, $plugin );
          // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html_plugin_row() renders a download button; wp_kses_post() would strip it, and its own values are escaped internally.
          echo self::html_plugin_row( $plugin );
          ?>
				</div>
			</div>
			<?php

			return ob_get_clean();
		}

		/**
		 * License row html for an add-on covered by a Liquid Web license
		 *
		 * @return string
		 * @since 4.19.0
		 */
		private static function html_harbor_license_row() {
			return sprintf(
				'<div class="give-license-row give-clearfix"><div class="give-license-top give-clearfix"><div class="give-license-top-column"><div class="give-license__status"><span class="dashicons dashicons-yes"></span>&nbsp;%s</div></div></div></div>',
				sprintf(
					/* translators: %s: URL of the Unified License Manager page. */
					__( 'Licensed through your Liquid Web license. Manage it in the <a href="%s">Unified License Manager</a>.', 'give' ),
					esc_url( lw_harbor_get_license_page_url() )
				)
			);
		}

		/**
		 * Get add-on item html
		 * Note: only for internal use
		 *
		 * @param array $license
		 *
		 * @return string
		 * @since 4.19.1 Escape output.
		 * @since 2.5.0
		 */
		private static function html_by_license( $license ) {
			ob_start();

			$license['renew_url'] = self::$checkout_url . "?edd_license_key={$license['license_key']}";
			?>
			<div class="give-addon-wrap">
				<div class="give-addon-inner">
					<?php
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html_license_row() renders license activate/deactivate buttons; wp_kses_post() would strip the button elements, and its own values are escaped internally.
					echo self::html_license_row( $license );

					$addons = $license['download'];

					if ( empty( $license['is_all_access_pass'] ) ) {
						$addons = [ $license ];
					}

					foreach ( $addons as $addon ) {
						$default_plugin = [
							// In single license key we will get item_name instead of name.
							'Name'          => ! empty( $addon['item_name'] ) ? $addon['item_name'] : $addon['name'],

							'ChangeLogSlug' => $addon['readme'],
							'Version'       => $addon['current_version'],
							'Status'        => 'not installed',

							// In single license key we will get download instead of file.
							'DownloadURL'   => ! empty( $addon['download'] ) ? $addon['download'] : $addon['file'],

						];

						$plugin = wp_parse_args(
							self::get_plugin_by_slug( $addon['plugin_slug'] ),
							$default_plugin
						);

						$plugin['Name'] = false !== strpos( $plugin['Name'], 'Give' )
							? $plugin['Name']
							: self::build_plugin_name_from_slug( $addon['plugin_slug'] );

						$plugin['License'] = $license;

						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html_plugin_row() renders a download button; wp_kses_post() would strip it, and its own values are escaped internally.
						echo self::html_plugin_row( $plugin );
					}
					?>
				</div>
			</div>
			<?php

			return ob_get_clean();
		}


		/**
		 * license row html
		 *
		 * @param array $license
		 * @param array $plugin
		 *
		 * @return string
		 * @since 4.19.1 Escape output and use gmdate() instead of date(), and add translators comments.
		 * @since 2.5.0
		 */
		private static function html_license_row( $license, $plugin = [] ) {
			ob_start();

			$is_license          = $license && ! empty( $license['license_key'] );
			$license_key         = $is_license ? $license['license_key'] : '';
			$license_is_inactive = $license_key && ! in_array( $license['license'], [ 'valid', 'expired' ] );
			$expires_timestamp   = $is_license ? strtotime( $license['expires'] ) : '';
			$is_license_expired  = $is_license && ( 'expired' === $license['license'] || $expires_timestamp < time() );
			$addon_dir           = ! empty( $plugin['Dir'] ) ? $plugin['Dir'] : ( ! empty( $license['plugin_slug'] ) ? $license['plugin_slug'] : '' );
			?>
			<div class="give-license-row give-clearfix">
				<div class="give-license-notice-container"></div>
				<div class="give-license-top give-clearfix">

					<div class="give-license-top-column give-license-key-field-wrap">

						<div class="give-license__key<?php echo $license_key ? ' give-has-license-key' : ''; ?>">
							<?php $value = $license_key ? give_hide_char( $license['license_key'], 5 ) : ''; ?>
							<label for="give-license-addon-key-field" class="give-license-top-header"><?php esc_html_e( 'License Key', 'give' ); ?></label>
							<input id="give-license-addon-key-field" type="text" autocomplete="off" value="<?php echo esc_attr( $value ); ?>"<?php echo $value ? ' readonly' : ''; ?>>
							<?php if ( ! $license_key ) : ?>
								<button class="give-button__license-activate button-primary" data-addon="<?php echo esc_attr( $addon_dir ); ?>">
									<?php esc_html_e( 'Activate', 'give' ); ?>
								</button>
							<?php elseif ( $license_is_inactive ) : ?>
								<button class="give-button__license-reactivate button-primary" data-addon="<?php echo esc_attr( $addon_dir ); ?>" data-license="<?php echo esc_attr( $license['license_key'] ); ?>">
									<?php esc_html_e( 'Reactivate', 'give' ); ?>
								</button>
							<?php else : ?>

								<?php
								echo sprintf(
									'<button class="give-license__deactivate button button-secondary" data-license-key="%2$s" data-item-name="%3$s"  data-plugin-dirname="%5$s" data-nonce="%4$s">%1$s</button>',
									esc_html__( 'Deactivate', 'give' ),
									esc_attr( $license['license_key'] ),
									esc_attr( $license['item_name'] ),
									esc_attr( wp_create_nonce( "give-deactivate-license-{$license['item_name']}" ) ),
									esc_attr( ! empty( $license['plugin_slug'] ) ? $license['plugin_slug'] : '' )
								);
								?>

							<?php endif; ?>

							<div class="give-license__status">
								<?php
								echo $license_key && ! $license_is_inactive
									? sprintf(
										'<span class="dashicons dashicons-%2$s"></span>&nbsp;%1$s',
										$is_license_expired
											? esc_html__( 'License is expired. Please activate your license key.', 'give' )
											: esc_html__( 'License is active and you are receiving updates and support.', 'give' ),
										$is_license_expired
											? 'no'
											: 'yes'
									)
									: sprintf(
										'<span class="dashicons dashicons-no"></span> %1$s %2$s',
										esc_html__( 'License is inactive.', 'give' ),
										$license_is_inactive
											? wp_kses_post( sprintf(
												/* translators: %1$s: URL of the account page */
												__( 'Please <a href="%1$s" target="_blank">Visit your dashboard</a> to check this license details and activate this license to receive updates and support.', 'give' ),
												esc_url( self::get_account_url() )
											) )
											: esc_html__( 'Please activate your license key.', 'give' )
									);
								?>
							</div>
						</div>
					</div>

					<div class="give-license-top-column give-license-info-field-wrap">
						<h3 class="give-license-top-header"><?php esc_html_e( 'License Information', 'give' ); ?></h3>
						<?php
						// @todo: handle all license status;
						if ( $license_key ) :
							?>

							<?php if ( $license_key ) : ?>
								<?php
								echo sprintf(
									'<p class="give-license-renewal-date"><span class="dashicons dashicons-calendar-alt"></span> <strong>%1$s</strong> %2$s</p>',
									$is_license_expired ? esc_html__( 'Expired:', 'give' ) : esc_html__( 'Renews:', 'give' ),
									esc_html( gmdate( give_date_format(), $expires_timestamp ) )
								);
								?>
							<?php endif; ?>

							<?php
							if ( $is_license_expired ) {
								// @todo: need to test renew license link
								echo sprintf(
									'<a href="%1$s" target="_blank">%2$s</a>',
									esc_url( $license['renew_url'] ),
									esc_html__( 'Renew to manage sites', 'give' )
								);
							} elseif ( $license_key ) {
								if ( ! $license['activations_left'] ) {
									echo sprintf(
										'<span class="give-license-activations-left">%1$s</span>',
										esc_html__( 'No activations remaining', 'give' )
									);
								} else {
									echo sprintf(
										'<span class="give-license-activations-left"><span class="give-license-activations-remaining-icon wp-ui-highlight">%1$s</span> %2$s</span>',
										esc_html( $license['activations_left'] ),
										esc_html( _n( 'Activation Remaining', 'Activations Remaining', $license['activations_left'], 'give' ) )
									);
								}
							}
							?>
						<?php else : ?>

							<p class="give-field-description"><?php esc_html_e( 'This is an unlicensed add-on and is not receiving updates or support. Please activate your license key to fix the issue.', 'give' ); ?></p>

						<?php endif; ?>
					</div>

					<div class="give-license-top-column">
						<h3 class="give-license-top-header"><?php esc_html_e( 'License Actions', 'give' ); ?></h3>

						<?php
						// Purchase license link.
						if ( ! $license_key ) :
							?>
							<?php
							echo sprintf(
								'<a class="give-button button-secondary" href="%1$s" target="_blank">%2$s</a>',
								esc_url( $license['purchase_link'] ),
								esc_html__( 'Purchase License', 'give' )
							);
							?>
						<?php endif; ?>

						<?php
						// Manage license link on GiveWP.com
						if ( ! $is_license_expired && $license_key ) {
							echo sprintf(
								'<a href="%1$spurchase-history/?license_id=%2$s&action=manage_licenses&payment_id=%3$s" target="_blank" class="give-license-action-link">%4$s</a>',
								esc_url( trailingslashit( self::get_website_url() ) ),
								esc_attr( $license['license_id'] ),
								esc_attr( $license['payment_id'] ),
								esc_html__( 'Manage License', 'give' )
							);
							echo sprintf(
								'<a href="%1$spriority-support/" target="_blank" class="give-license-action-link">%2$s</a>',
								esc_url( trailingslashit( self::get_website_url() ) ),
								esc_html__( 'Access Support', 'give' )
							);
						}
						?>

					</div>
				</div>
			</div>
			<?php
			return ob_get_clean();
		}


		/**
		 * Plugin row html
		 *
		 * @param array $plugin
		 *
		 * @return string
		 * @since 4.21.0.2 Only link the Download button to the license server.
		 * @since 4.19.1 Escape output.
		 * @since 2.5.0
		 */
		public static function html_plugin_row( $plugin ) {
			// Bailout.
			if ( ! $plugin ) {
				return '';
			}

			$download_url = give_is_license_server_url( $plugin['DownloadURL'] ) ? $plugin['DownloadURL'] : '';

			$is_license         = $plugin['License'] && ! empty( $plugin['License']['license_key'] );
			$expires_timestamp  = $is_license ? strtotime( $plugin['License']['expires'] ) : '';
			$is_license_expired = $is_license && ( 'expired' === $plugin['License']['license'] || $expires_timestamp < time() );
			ob_start();
			?>
			<div class="give-addon-info-wrap give-clearfix">

				<div class="give-addon-info-left">
					<span class="give-addon-name">
						<?php echo esc_html( $plugin['Name'] ); ?>
					</span>
					<span class="give-addon-version">
						<?php echo sprintf( '%1$s %2$s', esc_html__( 'Version', 'give' ), esc_html( $plugin['Version'] ) ); ?>
					</span>
				</div>

				<div class="give-addon-info-right">
					<?php
					echo sprintf(
						'<a href="%1$s" class="give-ajax-modal give-addon-view-changelog" title="%3$s">%2$s</a>',
						esc_url( give_modal_ajax_url(
							[
								'url'            => filter_var( $plugin['ChangeLogSlug'], FILTER_VALIDATE_URL )
									? urldecode_deep( $plugin['ChangeLogSlug'] )
									: urlencode_deep( give_get_addon_readme_url( $plugin['ChangeLogSlug'] ) ),
								'show_changelog' => 1,
							]
						) ),
						esc_html__( 'View Changelog', 'give' ),
						esc_attr( __( 'Changelog of', 'give' ) . " {$plugin['Name']}" )
					);
					?>

					<?php
					// Activation status.
					if ( in_array( $plugin['Status'], [ 'active', 'inactive' ] ) ) {
						echo sprintf(
							'<span class="give-addon-activation-status give-addon-activation-status__%1$s">%1$s</span>',
							'active' === $plugin['Status'] ? esc_html__( 'activated', 'give' ) : esc_html__( 'installed', 'give' )
						);
					}

					printf(
						'<%3$s class="give-button button button-secondary button-small" href="%1$s"%4$s><span class="dashicons dashicons-download"></span>%2$s</%3$s>',
						esc_url( $download_url ),
						esc_html__( 'Download', 'give' ),
						$is_license_expired || ! $download_url ? 'button' : 'a',
						$is_license_expired || ! $download_url ? ' disabled' : ''
					);
					?>
				</div>
			</div>
			<?php

			return ob_get_clean();
		}


		/**
		 * Get refresh license status
		 *
		 * @return mixed|void
		 * @since 4.19.1 Use gmdate() instead of date().
		 * @since 2.5.0
		 */
		public static function refresh_license_status() {
			return get_option(
				'give_licenses_refreshed_last_checked',
				[
					'compare' => gmdate( 'Ymd' ),
					'time'    => time(),
					'count'   => 0,
				]
			);
		}

		/**
		 * Get all download slugs from all access pass key.
		 * Note: only for internal use and will be refactored in the  future.
		 *
		 * @param array $license All access pass license data
		 *
		 * @return string[]
		 * @since 2.6.3
		 */
		public static function getAddonSlugsFromAllAccessPassLicense( $license ) {
			$result = [];

			foreach ( $license['download'] as $download ) {
				$result[] = $download['plugin_slug'];
			}

			return $result;
		}

        /**
         * Returns the API URL for license requests, checking for a constant first.
         *
         * @since 3.20.0
         */
        public static function get_api_url(): string
        {
            if (defined('GIVE_LICENSE_API_URL')) {
                return GIVE_LICENSE_API_URL;
            }

            return self::$api_url;
        }
	}

endif; // end class_exists check.

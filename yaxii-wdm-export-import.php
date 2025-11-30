<?php
/**
 * Plugin Name: Yaxii WDM Export/Import
 * Plugin URI: https://yaxii.dev
 * Description: Export and Import TranslatePress translations across websites.
 * Version: 1.0.0
 * Author: Yaxii
 * Author URI: https://yaxii.dev
 * License: GPLv2 or later
 * Text Domain: yaxii-wdm-export-import
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Yaxii_WDM_Export_Import {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_action( 'admin_post_yaxii_wdm_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_yaxii_wdm_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_yaxii_wdm_cleanup', array( $this, 'handle_cleanup' ) );
	}

	public function handle_export() {
		check_admin_referer( 'yaxii_wdm_export_action', 'yaxii_wdm_export_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized user' );
		}

		global $wpdb;

		$export_data = array(
			'tables'  => array(),
			'options' => array(),
			'version' => '1.0.0',
		);

		// 1. Export Tables
		$tables = $wpdb->get_results( "SHOW TABLES LIKE '{$wpdb->prefix}trp_%'", ARRAY_N );
		foreach ( $tables as $table ) {
			$table_name = $table[0];
			// Remove prefix for portability
			$clean_table_name = str_replace( $wpdb->prefix, '', $table_name );
			
			$rows = $wpdb->get_results( "SELECT * FROM {$table_name}", ARRAY_A );
			$export_data['tables'][ $clean_table_name ] = $rows;
		}

		// 2. Export Options
		$options = $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE 'trp_%'", ARRAY_A );
		foreach ( $options as $option ) {
			$export_data['options'][] = $option;
		}

		// Download JSON
		$filename = 'yaxii-translatepress-export-' . date( 'Y-m-d-H-i-s' ) . '.json';
		
		header( 'Content-Description: File Transfer' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
		header( 'Content-Type: application/json; charset=' . get_option( 'blog_charset' ), true );

		echo json_encode( $export_data );
		exit;
	}

	public function handle_import() {
		check_admin_referer( 'yaxii_wdm_import_action', 'yaxii_wdm_import_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized user' );
		}

		if ( empty( $_FILES['import_file']['tmp_name'] ) ) {
			wp_die( 'Please upload a file.' );
		}

		$json_content = file_get_contents( $_FILES['import_file']['tmp_name'] );
		$data         = json_decode( $json_content, true );

		if ( empty( $data ) || ! is_array( $data ) ) {
			wp_die( 'Invalid JSON file.' );
		}

		// Check if TranslatePress is active
		if ( ! class_exists( 'TRP_Translate_Press' ) && ! defined( 'TRP_PLUGIN_DIR' ) ) {
			wp_die( 'TranslatePress must be installed and active to import translations.' );
		}

		global $wpdb;
		$truncate = isset( $_POST['truncate_tables'] ) && $_POST['truncate_tables'] == '1';

		// 1. Import Tables
		if ( ! empty( $data['tables'] ) ) {
			foreach ( $data['tables'] as $clean_table_name => $rows ) {
				$table_name = $wpdb->prefix . $clean_table_name;

				// Check if table exists
				if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) != $table_name ) {
					// Table doesn't exist, maybe create it? 
					// For now, we assume TranslatePress is installed and tables exist.
					// If not, we skip or could try to create schema (complex).
					continue;
				}

				if ( $truncate ) {
					$wpdb->query( "TRUNCATE TABLE $table_name" );
				}

				foreach ( $rows as $row ) {
					$wpdb->insert( $table_name, $row );
				}
			}
		}

		// 2. Import Options
		if ( ! empty( $data['options'] ) ) {
			foreach ( $data['options'] as $option ) {
				$option_name  = $option['option_name'];
				$option_value = $option['option_value'];
				$autoload     = $option['autoload'];

				// Unserialize the value because update_option/add_option expects raw data
				// and will re-serialize it. Also, sanitization hooks expect unserialized data.
				$option_value = maybe_unserialize( $option_value );

				// Update or add option
				if ( get_option( $option_name ) !== false ) {
					update_option( $option_name, $option_value, $autoload );
				} else {
					add_option( $option_name, $option_value, '', $autoload );
				}
			}
		}

		// Redirect back
		wp_redirect( admin_url( 'admin.php?page=yaxii-wdm-export-import&tab=import&message=success' ) );
		exit;
	}

	public function handle_cleanup() {
		check_admin_referer( 'yaxii_wdm_cleanup_action', 'yaxii_wdm_cleanup_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized user' );
		}

		global $wpdb;

		// 1. Drop Tables
		$tables = $wpdb->get_results( "SHOW TABLES LIKE '{$wpdb->prefix}trp_%'", ARRAY_N );
		foreach ( $tables as $table ) {
			$table_name = $table[0];
			$wpdb->query( "DROP TABLE IF EXISTS $table_name" );
		}

		// 2. Delete Options
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'trp_%'" );

		// Redirect back
		wp_redirect( admin_url( 'admin.php?page=yaxii-wdm-export-import&tab=cleanup&message=cleanup_success' ) );
		exit;
	}

	public function add_admin_menu() {
		add_menu_page(
			'Yaxii WDM Export/Import',
			'Yaxii WDM Export/Import',
			'manage_options',
			'yaxii-wdm-export-import',
			array( $this, 'render_admin_page' ),
			'dashicons-translation',
			99
		);
	}

	public function enqueue_styles() {
		// Enqueue styles if needed
	}

	public function render_admin_page() {
		$active_tab = isset( $_GET['tab'] ) ? $_GET['tab'] : 'export';
		?>
		<div class="wrap">
			<h1>Yaxii WDM Export/Import</h1>
			<h2 class="nav-tab-wrapper">
				<a href="?page=yaxii-wdm-export-import&tab=export" class="nav-tab <?php echo $active_tab == 'export' ? 'nav-tab-active' : ''; ?>">Export</a>
				<a href="?page=yaxii-wdm-export-import&tab=import" class="nav-tab <?php echo $active_tab == 'import' ? 'nav-tab-active' : ''; ?>">Import</a>
				<a href="?page=yaxii-wdm-export-import&tab=cleanup" class="nav-tab <?php echo $active_tab == 'cleanup' ? 'nav-tab-active' : ''; ?>">Cleanup</a>
			</h2>

			<div class="yaxii-wdm-content">
				<?php
				if ( $active_tab == 'export' ) {
					$this->render_export_tab();
				} elseif ( $active_tab == 'import' ) {
					$this->render_import_tab();
				} else {
					$this->render_cleanup_tab();
				}
				?>
			</div>
		</div>
		<?php
	}

	// ... (render_export_tab and render_import_tab remain unchanged)

	private function render_cleanup_tab() {
		if ( isset( $_GET['message'] ) && $_GET['message'] == 'cleanup_success' ) {
			?>
			<div class="notice notice-success is-dismissible">
				<p>TranslatePress data cleaned up successfully! You can now reinstall/reactivate TranslatePress.</p>
			</div>
			<?php
		}
		?>
		<div class="card">
			<h2>Cleanup / Reset TranslatePress Data</h2>
			<p>Use this tool to completely remove all TranslatePress tables and options from your database.</p>
			<div class="notice notice-error inline">
				<p><strong>DANGER:</strong> This will delete ALL translations and TranslatePress settings. This action cannot be undone.</p>
			</div>
			<br>
			<form method="post" action="<?php echo admin_url( 'admin-post.php' ); ?>" onsubmit="return confirm('Are you sure you want to delete all TranslatePress data? This cannot be undone.');">
				<input type="hidden" name="action" value="yaxii_wdm_cleanup">
				<?php wp_nonce_field( 'yaxii_wdm_cleanup_action', 'yaxii_wdm_cleanup_nonce' ); ?>
				<button type="submit" class="button button-link-delete button-hero">Delete All TranslatePress Data</button>
			</form>
		</div>
		<?php
	}


	private function render_export_tab() {
		?>
		<div class="card">
			<h2>Export Translations</h2>
			<p>Click the button below to export all TranslatePress translations and settings to a JSON file.</p>
			<form method="post" action="<?php echo admin_url( 'admin-post.php' ); ?>">
				<input type="hidden" name="action" value="yaxii_wdm_export">
				<?php wp_nonce_field( 'yaxii_wdm_export_action', 'yaxii_wdm_export_nonce' ); ?>
				<button type="submit" class="button button-primary button-hero">Export Translations</button>
			</form>
		</div>
		<?php
	}

	private function render_import_tab() {
		if ( isset( $_GET['message'] ) && $_GET['message'] == 'success' ) {
			?>
			<div class="notice notice-success is-dismissible">
				<p>Translations imported successfully!</p>
			</div>
			<?php
		}
		?>
		<div class="card">
			<h2>Import Translations</h2>
			<p>Upload the JSON file exported from another site.</p>
			<div class="notice notice-warning inline">
				<p><strong>Warning:</strong> Importing translations may overwrite existing translations on this site. Please make sure you have a backup.</p>
			</div>
			<br>
			<form method="post" enctype="multipart/form-data" action="<?php echo admin_url( 'admin-post.php' ); ?>">
				<input type="hidden" name="action" value="yaxii_wdm_import">
				<?php wp_nonce_field( 'yaxii_wdm_import_action', 'yaxii_wdm_import_nonce' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="import_file">Translation File (JSON)</label></th>
						<td><input type="file" name="import_file" id="import_file" accept=".json" required></td>
					</tr>
					<tr>
						<th scope="row">Options</th>
						<td>
							<label><input type="checkbox" name="truncate_tables" value="1" checked> Clear existing translations before import (Recommended)</label>
						</td>
					</tr>
				</table>
				<p class="submit">
					<button type="submit" class="button button-primary button-hero">Import Translations</button>
				</p>
			</form>
		</div>
		<?php
	}
}

new Yaxii_WDM_Export_Import();

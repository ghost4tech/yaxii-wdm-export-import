# Yaxii WDM Export/Import

A WordPress plugin to easily export and import TranslatePress translations across websites.

## Description

This plugin allows you to export all your TranslatePress translations (tables and options) from one WordPress site and import them into another. This is perfect for developers who want to reuse translations across multiple client sites or migrate translations between staging and production environments.

## Features

-   **Export**: Generates a JSON file containing all `wp_trp_*` tables and `trp_*` options.
-   **Import**: Uploads the JSON file and imports the data into the target site.
-   **Prefix Handling**: Automatically handles database prefix changes (e.g., `wp_` to `custom_`) during import.
-   **Clean Import**: Option to truncate existing TranslatePress tables before import to ensure a clean state.

## Installation

1.  Download the plugin folder.
2.  Upload `yaxii-wdm-export-import` to the `/wp-content/plugins/` directory.
3.  Activate the plugin through the 'Plugins' menu in WordPress.

## Usage

### Exporting Translations
1.  Go to **Yaxii WDM Export/Import** in the admin dashboard.
2.  Click on the **Export** tab.
3.  Click the **Export Translations** button.
4.  Save the generated `.json` file.

### Importing Translations
1.  Go to **Yaxii WDM Export/Import** in the admin dashboard on the target site.
2.  Click on the **Import** tab.
3.  Upload the `.json` file you exported.
4.  (Optional) Check "Clear existing translations before import" (Recommended).
5.  Click **Import Translations**.

## Warning

**Backup your database before importing!**
If you choose to "Clear existing translations", the plugin will truncate (empty) your TranslatePress tables before importing the new data. This action is irreversible.

## License

GPLv2 or later.

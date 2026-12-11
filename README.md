# Eckohaus_GtinSync

Magento 2 module designed primarily for GS1 `.xlsx` workbook exports—while remaining compatible with Google Sheets and `.csv` exports—to add a `gtin` EAV product attribute, validate GS1 check digits (`8`, `12`, `13`, and `14` digits), and sync GTINs and Virtual products via both Magento Admin and CLI (`eckohaus:gtin:sync`).

## What It Does & Why It Helps
- **Built for GS1 `.xlsx` exports first:** Ingests native `.xlsx` spreadsheets directly from GS1 without requiring manual format conversion, while also supporting `.csv` and Google Sheets exports.
- **Canonical `gtin` attribute on products:** Stores each item's GTIN directly on the Magento product record instead of leaving barcode assignments scattered across spreadsheets.
- **GS1 check-digit validation:** Checks digit formatting, length, and check digits before saving so bad entries or spreadsheet formatting slips are caught early.
- **Repeatable Admin & CLI sync:** Lets you preview changes with dry-run mode, create missing Virtual products, overwrite existing product attributes, skip unchanged records, and push batch GTIN updates cleanly.
- **Ready for downstream catalog use:** Keeps validated GTINs attached to SKUs in Magento so they are available for catalog exports, feeds, and partner integrations.

## Module Structure
- `registration.php` & `etc/module.xml`: Module registration and declaration
- `Setup/Patch/Data/AddGtinAttribute.php`: Data patch adding the `gtin` product attribute
- `Model/Gs1/MainSheetReader.php`: Reads GS1 workbook data (main sheet starting at Row 6+)
- `Model/GtinValidator.php`: Validates GTIN formatting, length, and check digits
- `Model/CatalogImporter.php`: Creates Virtual products and updates catalog product attributes
- `Console/Command/SyncGtinCommand.php`: CLI command (`eckohaus:gtin:sync`) for running imports from the terminal
- `Controller/Adminhtml/Import/Index.php` & `Controller/Adminhtml/Import/Upload.php`: Adminhtml import page and file upload controllers
- `view/adminhtml/layout/gtinsync_import_index.xml` & `view/adminhtml/templates/import/form.phtml`: Admin import form layout and template
- `etc/adminhtml/menu.xml`, `etc/adminhtml/routes.xml`, `etc/acl.xml`, & `etc/di.xml`: Admin menu (`Catalog -> GS1 GTIN Sync`), routing, ACL permissions, and DI configuration

## Spreadsheet Layout (`.xlsx` Primary / Google Sheets & `.csv` Compatible)
GS1 workbook imports read from the main worksheet starting at Row 6+, and tabular/CSV imports can follow the `sku` / `gtin` layout (for example `sku` in Column A and `gtin` in Column B):

| sku | gtin |
| --- | --- |
| EKH-ARCH-STD | 5065029312010 |

## Magento Admin Usage
1. Navigate to **Catalog -> GS1 GTIN Sync** (`gtinsync/import/index`).
2. Select a GS1 export `.xlsx` file (main sheet, Row 6+).
3. Toggle **Create Missing Virtual Products**, **Overwrite Existing Product Attributes**, and **Dry Run (Preview Only)** as needed.
4. Click **Run GS1 Import**.

## CLI Usage

```bash
# Preview validation and SKU updates from a GS1 .xlsx export without saving
php bin/magento eckohaus:gtin:sync --file=/path/to/gs1-export.xlsx --dry-run

# Sync validated GTINs from a GS1 .xlsx export into Magento
php bin/magento eckohaus:gtin:sync --file=/path/to/gs1-export.xlsx

# Also compatible with CSV / Google Sheets exports
php bin/magento eckohaus:gtin:sync --file=/path/to/gtins.csv
```
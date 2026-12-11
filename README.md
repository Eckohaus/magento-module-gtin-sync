# Eckohaus_GtinSync — Instruction Manual

## Overview
`Eckohaus_GtinSync` is a Magento 2 module that registers a `gtin` product attribute, validates GS1 check digits (`8`, `12`, `13`, and `14` digits), and synchronizes GTINs and Virtual products through Magento Admin or the CLI (`eckohaus:gtin:sync`). It is designed primarily for GS1 `.xlsx` workbook exports and also accepts `.csv` and Google Sheets exports.

## Included Components
- `registration.php` & `etc/module.xml`: Module registration and version declaration
- `Setup/Patch/Data/AddGtinAttribute.php`: Data patch creating the `gtin` EAV product attribute
- `Model/Gs1/MainSheetReader.php`: Reader for GS1 workbooks (main worksheet starting at Row 6+)
- `Model/GtinValidator.php`: Validator for GTIN digit format, length, and GS1 check digit
- `Model/CatalogImporter.php`: Importer for creating Virtual products and updating product attributes
- `Console/Command/SyncGtinCommand.php`: CLI command (`eckohaus:gtin:sync`)
- `Controller/Adminhtml/Import/Index.php` & `Controller/Adminhtml/Import/Upload.php`: Admin interface and upload handlers
- `view/adminhtml/layout/gtinsync_import_index.xml` & `view/adminhtml/templates/import/form.phtml`: Admin import form layout and template
- `etc/adminhtml/menu.xml`, `etc/adminhtml/routes.xml`, `etc/acl.xml`, & `etc/di.xml`: Admin menu (`Catalog -> GS1 GTIN Sync`), routes, ACL rules, and DI wiring

## Input File Specifications
- **Primary format (`.xlsx`):** GS1 workbook export; data is read from the main worksheet starting at Row 6+.
- **Secondary formats (`.csv` / Google Sheets export):** Tabular rows following the `sku` and `gtin` columns (for example, `sku` in Column A and `gtin` in Column B):

| sku | gtin |
| --- | --- |
| EKH-ARCH-STD | 5065029312010 |

## Magento Admin Operation
1. Go to **Catalog -> GS1 GTIN Sync** (`gtinsync/import/index`).
2. Upload a GS1 `.xlsx` file (main sheet, Row 6+).
3. Set the switches as required:
   - **Create Missing Virtual Products**
   - **Overwrite Existing Product Attributes**
   - **Dry Run (Preview Only)**
4. Select **Run GS1 Import**.

## CLI Operation

```bash
# Preview validation and SKU updates without writing changes
php bin/magento eckohaus:gtin:sync --file=/path/to/gs1-export.xlsx --dry-run

# Run import from a GS1 .xlsx workbook
php bin/magento eckohaus:gtin:sync --file=/path/to/gs1-export.xlsx

# Run import from a CSV or Google Sheets export
php bin/magento eckohaus:gtin:sync --file=/path/to/gtins.csv
```

## Post-Operation Maintenance
After non-dry-run imports, clear caches and run `indexer:reindex` as needed so storefront and catalog index data reflect the updated records.
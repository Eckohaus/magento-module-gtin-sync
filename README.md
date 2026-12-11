# Eckohaus_GtinSync

## Overview
`Eckohaus_GtinSync` is a Magento 2 module that registers a `gtin` product attribute, validates GS1 check digits (`8`, `12`, `13`, and `14` digits), and synchronizes GTINs and Virtual products through Magento Admin or the CLI (`eckohaus:gtin:sync`). It is designed primarily for GS1 `.xlsx` workbook exports (`Main` worksheet starting at Row 6+) and also accepts `.csv` and Google Sheets exports.

## Included Components (Developer)
- `registration.php` & `etc/module.xml`: Module registration and version declaration
- `Setup/Patch/Data/AddGtinAttribute.php`: Data patch creating the `gtin` EAV product attribute
- `Model/Gs1/MainSheetReader.php`: Reader for GS1 workbooks (main worksheet starting at Row 6+)
- `Model/GtinValidator.php`: Validator for GTIN digit format, length, and GS1 check digit
- `Model/CatalogImporter.php`: Importer for creating Virtual products and updating product attributes
- `Console/Command/SyncGtinCommand.php`: CLI command (`eckohaus:gtin:sync`)
- `Controller/Adminhtml/Import/Index.php` & `Controller/Adminhtml/Import/Upload.php`: Admin interface and upload handlers
- `view/adminhtml/layout/gtinsync_import_index.xml` & `view/adminhtml/templates/import/form.phtml`: Admin import form layout and template
- `etc/adminhtml/menu.xml`, `etc/adminhtml/routes.xml`, `etc/acl.xml`, & `etc/di.xml`: Admin menu (`Catalog -> GS1 GTIN Sync`), routes, ACL rules, and DI wiring

## GS1 Imported Attributes & Handling (Client Reference)
| GS1 Attribute / Sub-Column | Requirement / Repeating Slots | Description & How It Is Handled |
| --- | --- | --- |
| **GTIN-13** (`Number [1]`) | Mandatory identifier | 13-digit GS1 trade item number. Checked for digit format, length, and GS1 check digit before saving, and stored on the canonical `gtin` product attribute in Magento. |
| **Status** (`Status*`) | Mandatory for GTIN-13 assignment | Item lifecycle state (such as `[ACTIVE]` or `[INACTIVE]`). Records the active or inactive status of the GTIN allocation. |
| **Product description** (`Product description*`) | Mandatory for GTIN-13 & Verified by GS1 | Primary consumer-facing product summary built from brand, product type description, net content (plus variant and sub-brand where applicable). |
| **Brand** (`Brand*`) | Required for Verified by GS1 | Primary consumer-facing brand name associated with the item. |
| **Sub-brand** (`Sub-brand`) | Optional | Secondary brand extension under the main brand, where applicable. |
| **Product type** (`Product type`) | Optional | Functional description of what the item is (without brand names), such as `Digital Audio Album` or `Archival Intermediary Service`. |
| **Variant** (`Variant`) | Optional | Distinguishing variation such as edition, flavour, fragrance, or version (excluding text already used in brand or sub-brand). |
| **Net content** & **Unit of measure** (`Net content*` / `Unit of measure*`) | Required for Verified by GS1 (`[1]`); optional slots `[2]`-`[4]` | Numeric quantity and unit of measure (such as `1` and `[EA] Each`) contained in the item. Repeating slots `[2]`-`[4]` allow additional measurements when needed. |
| **Global Product Classification (GPC)** (`Product category [1]`) | Required for Verified by GS1 | GS1 category classification code and label (for example `[10006239] Music - Digital`). |
| **Countries of sale** (`Countries of sale [1]`-`[10]`) | Required for Verified by GS1 (`[1]`); up to 10 country/region slots | Target markets/regions where the item is sold (such as `[826] United Kingdom of Great Britain and Northern Ireland` or `[360] Indonesia`), supporting up to 10 entries per row. |
| **Product image link** (`Product image [1]`) | Required for Verified by GS1 | Public URL pointing to the product image asset. |
| **Additional product description** (`Additional product description [1]`) | Optional | Extended product notes or promotional details (such as tracklists, provenance, or archival metadata). |
| **Packaging level** (`Packaging level [1]`) | Optional | Packaging hierarchy tier for the GTIN (for example `[BASE_UNIT_OR_EACH]`). |
| **Contact type** & **Contact details** (`Communication [1]`-`[4]`) | Optional (`[1]`-`[4]` pairs) | Communication channel type (such as `[WEBSITE]`) and associated URL or contact reference, across up to 4 slots. |
| **Additional product identification** & **Type** (`Additional product identification [1]`-`[4]`) | Optional (`[1]`-`[4]` pairs) | Alternative identifiers and their identifier type (such as `[FOR_INTERNAL_USE_1] Stock Keeping Unit` for SKU matching/Virtual product creation, or `[SUPPLIER_ASSIGNED] Supplier Assigned` for catalog/registration codes), across up to 4 slots. |
| **Updated** | System metadata | Timestamp of the last update in the GS1 export. |
| **Submit to VBG** (`Share Status`) | System metadata | Verified by GS1 (VbG) sharing status (for example `Yes - Previously Shared to VbG`). |
| **ID** | System metadata | Internal GS1 record UUID identifier for the row. |

### Handling Rules During an Import Run
1. **Read & Validate:** Reads rows from the `Main` worksheet starting at Row 6+ (or compatible `.csv` / Google Sheets rows) and runs digit format, length, and GS1 check-digit validation before writing.
2. **Match or Create Product:** Looks up the target SKU against existing catalog products; if missing and **Create Missing Virtual Products** is enabled, creates a Virtual product.
3. **Update, Skip, or Dry-Run:** Writes validated `gtin` data according to **Overwrite Existing Product Attributes**, skips unchanged records, and previews actions without saving when **Dry Run (Preview Only)** is active.
4. **Refresh Storefront Data:** After non-dry-run imports, clear caches and run `indexer:reindex` so storefront views and catalog indexes stay current.

## Input File Specifications
- **Primary format (`.xlsx`):** GS1 workbook export; data is read from the `Main` worksheet starting at Row 6+.
- **Secondary formats (`.csv` / Google Sheets export):** Tabular rows following the `sku` and `gtin` columns (for example, `sku` in Column A and `gtin` in Column B):

| sku | gtin |
| --- | --- |
| EKH-ARCH-STD | 5065029312010 |

## Magento Admin Operation
1. Go to **Catalog -> GS1 GTIN Sync** (`gtinsync/import/index`).
2. Upload a GS1 `.xlsx` file (`Main` sheet, Row 6+).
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
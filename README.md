# Eckohaus_GtinSync

Magento 2 module designed primarily for GS1 `.xlsx` workbook exports—while remaining compatible with Google Sheets and `.csv` exports—to add a `gtin` EAV product attribute, validate GS1 check digits (`8`, `12`, `13`, and `14` digits), and sync GTINs via CLI (`eckohaus:gtin:sync`).

## What It Does & Why It Helps
- **Built for GS1 `.xlsx` exports first:** Ingests native `.xlsx` spreadsheets directly from GS1 without requiring manual format conversion, while also supporting `.csv` and Google Sheets exports.
- **Canonical `gtin` attribute on products:** Stores each item's GTIN directly on the Magento product record instead of leaving barcode assignments scattered across spreadsheets.
- **GS1 check-digit validation:** Checks digit formatting, length, and check digits before saving so bad entries or spreadsheet formatting slips are caught early.
- **Repeatable CLI sync:** Lets you preview changes with `--dry-run`, skip unchanged records, and push batch GTIN updates cleanly.
- **Ready for downstream catalog use:** Keeps validated GTINs attached to SKUs in Magento so they are available for catalog exports, feeds, and partner integrations.

## Spreadsheet Layout (`.xlsx` Primary / Google Sheets & `.csv` Compatible)
Place `sku` in Column A and `gtin` in Column B on the first worksheet:

| sku | gtin |
| --- | --- |
| EKH-ARCH-STD | 5065029312010 |

## CLI Usage

```bash
# Preview validation and SKU updates from a GS1 .xlsx export without saving
php bin/magento eckohaus:gtin:sync --file=/path/to/gs1-export.xlsx --dry-run

# Sync validated GTINs from a GS1 .xlsx export into Magento
php bin/magento eckohaus:gtin:sync --file=/path/to/gs1-export.xlsx

# Also compatible with CSV / Google Sheets exports
php bin/magento eckohaus:gtin:sync --file=/path/to/gtins.csv
```

# Eckohaus_GtinSync

Magento 2 module that adds a `gtin` EAV product attribute, validates GS1 check digits (`8`, `12`, `13`, and `14` digits), and syncs GTINs from CSV or Google Sheets plain-text exports via CLI (`eckohaus:gtin:sync`).

## What It Does & Why It Helps
- **Canonical `gtin` attribute on products:** Stores each item's GTIN directly on the Magento product record instead of leaving barcode assignments scattered across spreadsheets.
- **GS1 check-digit validation:** Checks digit formatting, length, and check digits before saving so bad entries or spreadsheet conversion slips are caught early.
- **Repeatable CLI sync:** Lets you preview changes with `--dry-run`, skip unchanged records, and push batch GTIN updates cleanly from a CSV export.
- **Ready for downstream catalog use:** Keeps validated GTINs attached to SKUs in Magento so they are available for catalog exports, feeds, and partner integrations.

## CSV / Google Sheets Export Format
Export two columns (`sku` and `gtin`) as plain text/CSV without stray formatting:

```csv
sku,gtin
EKH-ARCH-STD,5065029312010
```

## CLI Usage

```bash
# Validate rows and preview updates without saving
php bin/magento eckohaus:gtin:sync --file=/path/to/gtins.csv --dry-run

# Sync validated GTINs into Magento
php bin/magento eckohaus:gtin:sync --file=/path/to/gtins.csv
```

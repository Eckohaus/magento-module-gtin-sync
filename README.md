# Eckohaus_GtinSync

Magento 2 module providing a `gtin` EAV product attribute, GS1 check-digit validation (`8`, `12`, `13`, and `14` digit GTINs), and an idempotent CLI sync command (`eckohaus:gtin:sync`) for CSV and Google Sheets plain-text exports.

## Scope & Boundaries
- **Catalog & Inventory Master:** Magento 2 stores structured product attributes (including `gtin`) and order routing.
- **Financial & Tax Accounting:** FreeAgent handles UK payroll, Companies House accounts, Corporation Tax, Self Assessment, and bank reconciliation separately.

## CSV / Google Sheets Export Format
Export two columns with no extra formatting or stray spaces:

```csv
sku,gtin
EKH-ARCH-STD,5065029312010
```

## CLI Usage

```bash
# Preview validation and SKU updates without saving changes
php bin/magento eckohaus:gtin:sync --file=/path/to/gtins.csv --dry-run

# Apply validated GTIN updates
php bin/magento eckohaus:gtin:sync --file=/path/to/gtins.csv
```

---
title: Product CSV Import and Export
menu_order: 40
meta_description: The catalog CSV format, exporting products, and the import flow with column mapping, a dry run, a queued job, and resume.
---

# Product CSV Import and Export

The products screen exports the catalog as CSV, and **Products → Import** reads the same format back. A file exported, edited in a spreadsheet, and imported again updates the products it came from.

## Export

On the products screen:

- **Export catalog** (`products.export-catalog`) exports every product matching the current search and filters.
- With rows selected, the **Export catalog CSV** bulk action (`export-catalog`) exports just those products.

Both need `product.viewAny`. A product with variants is written as one product row followed by one row per variant. Exports stop at `tables.export_max_rows` rows (10,000 by default). Files start with a UTF-8 byte-order mark so Excel reads them correctly.

The **Export selection** bulk action and the table's export route are different: they export the list's columns, not the catalog format.

## Import

The import screen (`/products/import`, page `EcommerceAdmin/Products/Import`) needs `product.create` or `product.update`.

1. **Upload** a CSV file (`.csv` or `.txt`, up to 10 MB and `imports.max_rows` rows, 5,000 by default). It's stored on the `imports.disk` disk (`local` by default). Comma, semicolon, and tab delimiters are detected, and a file saved as Windows-1252 is converted to UTF-8.
2. **Match columns.** Each header in the file is matched to a column below. Headers that match a column name (ignoring case, spaces, and punctuation) are matched for you, as are a few common names (`title`, `price`, `stock`, `quantity`, `category`, `tag`). Anything else can be ignored. **Edit mapping** goes back to this step.
3. **Check.** Every row is checked without writing anything, and the report lists the products that will be created and updated, and the rows with errors (with their line number and the reason, such as "Another product or variant already uses the SKU").
4. **Import.** The rows are applied by the queued `RunProductImport` job (on `imports.queue`, or the default queue). The page polls `products.import.progress` and shows the progress. Each row is saved on its own, so a row with an error is skipped and the rest still import.

How imports behave:

- An import belongs to the user who uploaded it. Opening the screen again returns to that user's latest unfinished import; **Discard** deletes it and opens the upload step.
- An import that stops part-way can be **resumed**; it carries on from the next row. A row whose write finished just before the worker stopped may be applied again; with a SKU or slug match, that's a harmless update.
- Only one worker runs an import at a time. The job may run for up to an hour (`RunProductImport::TIMEOUT`, 3600 seconds) and isn't retried, so set the queue connection's `retry_after` above 3600 seconds, or the queue will hand the job out again while it's still running.
- An import that has been queued or running with no word from its worker for longer than the job's timeout plus two minutes is marked failed, so it can be resumed.
- A leading apostrophe that the export added in front of `=`, `+`, `-`, or `@` is removed again on import.
- Up to 500 failed rows are listed per import; the report says when there were more. **Download failed rows** (`products.import.errors`) gives them as CSV.
- The uploaded file is deleted when the import completes or is discarded.
- Imports untouched for seven days (completed, failed, or abandoned) are deleted, with their files, by `php artisan ecommerce-admin-inertia:prune-imports`. Schedule it daily; see [Commands](../reference/commands.md).

Apply and resume carry a one-time token, so a double click queues the job once.

### Who can import what

Each row is applied with the permissions of the user who started the import:

- A row that creates a product needs `product.create`; a row that updates one needs `product.update`.
- A row that names a tag that doesn't exist yet needs `product.create`, because it creates the tag.
- Stock columns (`track_inventory`, `allow_backorder`, `quantity_on_hand`, `low_stock_threshold`) need `inventory.adjust`. Without it, they're skipped with a warning and the rest of the row is applied.

See [Authorization](../authorization.md).

### How rows are matched

- A **product row** updates the product with the same `sku`; failing that, the same `slug`. Otherwise it creates a product.
- A **variant row** (one with `variant_sku` or `variant_name`) updates the variant with the same `variant_sku`. Otherwise it creates a variant under the product its `sku` or `slug` names, which may be created by an earlier row of the same file.

On an existing product or variant, **an empty cell leaves that value alone.** On a new product, empty cells use the defaults (`simple` type, `draft` status). A new product needs a `sku` or a `slug`, so a later import can find it again.

## Columns

| Column | Product row | Variant row | Format |
|---|---|---|---|
| `type` | Product type key, such as `simple`, `variable`, `digital`. Defaults to `simple`. | Ignored | Registered type key |
| `name` | Required for new products | Ignored | Text |
| `slug` | Matches, or sets, the slug | Finds the product | Text (made URL-safe) |
| `sku` | Matches, or sets, the SKU | Finds the product | Text |
| `status` | `draft`, `active`, or `archived` | Ignored | |
| `short_description`, `description` | HTML; unsafe markup is removed | Ignored | Text or HTML |
| `barcode` | | Ignored | Text |
| `categories` | Replaces the product's categories | Ignored | Category slugs separated by `\|` |
| `tags` | Replaces the product's tags; new tags are created | Ignored | Tag names separated by `\|` |
| `weight`, `length`, `width`, `height` | | Ignored | Decimal number, such as `1.25` or `1,25`, up to four decimals |
| `weight_unit`, `dim_unit` | | Ignored | Such as `kg`, `cm` |
| `is_taxable` | | Ignored | Yes/no |
| `tax_class_key` | | Ignored | An existing tax class key |
| `is_featured` | Featured on storefronts | Ignored | Yes/no |
| `position` | Manual catalog order; lower comes first | Ignored | Whole number |
| `track_inventory`, `allow_backorder` | Stock settings | Stock settings | Yes/no |
| `quantity_on_hand` | Sets the count; changes are logged as "CSV import" | Same | Whole number |
| `low_stock_threshold` | | | Whole number |
| `variant_sku` | | Matches, or sets, the variant SKU (required) | Text |
| `variant_name` | | Variant name | Text |
| `price_{CUR}` | Price in that currency, such as `price_USD` | Same | Amount, such as `12.50` |
| `compare_at_price_{CUR}` | Compare-at price; needs `price_{CUR}` in the same row | Same | Amount |

- Linked products (upsells, cross-sells, related products) aren't part of the CSV. Edit them on the product form.
- Yes/no cells accept `1`/`0`, `yes`/`no`, `y`/`n`, and `true`/`false`.
- There's one `price_{CUR}` and `compare_at_price_{CUR}` pair for each currency the store has enabled. An import sets the product's regular price in that currency; scheduled prices are left alone.
- Product types without stock of their own get no stock values from a product row.
- Cells that start with `=`, `+`, `-`, `@`, a tab, or a carriage return are exported with a leading apostrophe so spreadsheets don't run them as formulas (plain numbers are left alone).

## Sample file

**Download a sample file** on the import screen (`products.import.sample`), or copy [`resources/samples/products-import-sample.csv`](https://github.com/ArtisanPack-UI/ecommerce-admin-inertia/blob/main/resources/samples/products-import-sample.csv). It creates a simple product, a variable product with two variants, and a digital product.

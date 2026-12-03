# Inter-entity package counts

For a destination product with an active exact-stock rule, stock output equals the package count multiplied by the selected dismantling BOM's output quantity. Purchase quantities, invoice values and valuation precision remain unchanged.

When a source line has no property link, no matching package-count movement, or a blank package-count value, use **one package**. Never reuse another line's property movement or infer a package count from purchased weight. A recorded positive whole count remains authoritative. Nonnumeric, zero, negative, fractional or ambiguous counts still fail, as do invalid BOM rules.

The immutable stock plan stores `package_count=1` and `property_movement_id=0` for a default. Zero denotes the absence of source movement evidence; it is not a fabricated source identifier. Plan reads expose `package_count_defaulted` from this identifier. No schema migration is required. Existing processed plans and successful invoice conversions are unchanged by a retry.

Assign the configured package-count property to the source product where the POS should capture it. Missing historical values can still use the one-package rule. Correct only the verified source store and its owned product metadata, preserving other properties and synchronization settings.

Validate with `php test/property_stock_conversion_test.php`. Native invoice, stock, valuation and retry integration requires the disposable Dolibarr fixture described by `test/property_stock_dolibarr_test.php`; never run that fixture against production. A runtime update needs only `class/zspropertystockservice.class.php`, with a backup and checksum readback. Do not reactivate the module.

# Filling an item from a platform's data

MoralCart accepts no platform's cart format as it is. Each carries things MoralCart should not receive, such as prices and customer details, and none reliably carries what matching needs. An agent builds the small item described in `check.md` from what the platform gives it, and sends only that.

The rule for every platform: send the identifiers, and nothing about the buyer, the price or the quantity.

## UCP catalog variant

For the Universal Commerce Protocol. Checked against UCP release `v2026-08-25`.

| Item field | From UCP |
|---|---|
| `ref` | The variant's ID, as the agent holds it. Returned untouched. |
| `merchant` | The domain of the business whose catalog the agent queried. |
| `gtin` | A value from the variant's `barcodes`, when one is present. |
| `title` | The variant's title. |
| `url` | The variant's URL. |
| `brand` | Nothing. UCP's product and variant have no brand, vendor or manufacturer field. Send a brand only if the agent has it from somewhere else. |
| `mpn`, `ids` | Nothing in UCP's core fields. |

Three things to know:

- **A marketplace seller is not identified.** A variant's `seller` carries a name and links, and no domain. `merchant` is the business whose catalog was queried, which on a marketplace is the marketplace. A list that targets a seller by domain therefore does not match a marketplace listing.
- **Brand is the gap.** Most lists are about brands. Where the store is the brand's own, the store's domain leads to the brand. Otherwise the agent sends the brand as text when it knows it, and the title is all that is left when it does not.
- **Categories.** UCP lets a variant carry a category from Google's taxonomy, Shopify's or the merchant's own. MoralCart's category targets use Google Product Taxonomy IDs. The item has no category field today: the category comes from the registry's product entry.

MoralCart plans UCP extensions of its own under the `com.moralcart.*` namespace, in which a merchant can declare a brand ID and a GTIN. Data in them flows from the merchant to the agent. Nothing about what a shopper values is sent to a merchant.

## Shopify storefront data (draft)

A draft, to be checked against Shopify's current documentation before anyone relies on it.

| Item field | From a product variant |
|---|---|
| `ref` | The variant's global ID, such as `gid://shopify/ProductVariant/123`. |
| `merchant` | The shop's primary domain. Not its `myshopify.com` name, unless that is the only one it has. |
| `gtin` | The variant's `barcode`, when it is 8, 12, 13 or 14 digits. Shops also put other things in this field. |
| `brand` | The product's `vendor`. Many shops put the brand there, and some put a supplier. |
| `title` | The product's title, with the variant's title after it when the product has more than one variant. |
| `url` | The product's page on the online store. |
| `mpn` | Nothing. The variant's `sku` is the shop's own stock code, not the maker's part number, and it is not sent as `mpn`. |

## Not written yet

WooCommerce, the Agentic Commerce Protocol, and marketplaces that identify products by their own catalog numbers. For the last kind the number belongs in `ids`, with the marketplace's domain as the authority, once it is decided which catalogs MoralCart recognizes.

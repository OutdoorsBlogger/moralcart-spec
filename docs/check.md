# Items, `check` and `check_cart`

An agent asks one question: which of the lists my owner follows name this item, and why? MoralCart answers with matches. Each match says which list, which action that list's publisher asks for, and the path that led there.

**MoralCart returns no verdict.** There is no allow or deny field, and no pass or fail. What to do with a match is decided by the buyer's agent, under the buyer's own rules.

An agent does not have to ask at all. It can fetch the lists and the registry snapshot and match on the device. The rules below are the same either way, and `reference/php/Matcher.php` is a small implementation of them that runs the test cases in `conformance/`.

Parts of this document are decided and parts are proposed. Proposed parts are marked. The shapes are starting points and may still change before the API is public.

## The item

An item is a set of optional identifiers. The caller sends what it has and nothing else: no price, no quantity, nothing about the buyer.

```json
{
  "ref": "gid://shopify/ProductVariant/123",
  "merchant": "example-general-store.example",
  "brand": "Example Tuna",
  "gtin": "09521001000116",
  "mpn": "EXAMPLE-TN-0001",
  "ids": [{ "authority": "example-tuna.example", "id": "chunk-light-5oz" }],
  "title": "Example Tuna Chunk Light 5 oz",
  "url": "https://example-general-store.example/products/example-tuna-chunk-light-5oz"
}
```

| Field | Meaning |
|---|---|
| `ref` | The caller's own line or variant ID. It is returned untouched, so that results map back to the cart. It is not matched. |
| `merchant` | The domain of the store. |
| `brand` | The brand, as text. |
| `gtin` | The barcode: 8, 12, 13 or 14 digits. It is padded to 14 before it is compared. |
| `mpn` | The maker's part number. |
| `ids` | Product IDs from other catalogs, each as `{ authority, id }` with the catalog named by its domain. Which catalogs are recognized is not decided. |
| `title`, `url` | The product's title and page. |

`platform-mapping.md` says how to fill an item from a platform's own data.

## How identifiers are compared

- **GTIN.** Digits only, padded on the left to 14, and the check digit must be valid. A number that fails its check digit matches nothing.
- **Domain.** Lower case, and reduced to the registrable domain by the Public Suffix List, with both of its sections. `www.example-general-store.example` and `example-general-store.example` are the same store.
- **Name.** A brand name is compared after these steps, in this order (normalizer version 1):
  1. Replace the trade mark sign (U+2122) and the service mark sign (U+2120) with a space.
  2. Apply Unicode normalization form NFKC.
  3. Lower-case with the Unicode default mapping. No locale is involved.
  4. Replace `ß` with `ss`, `æ` with `ae`, `œ` with `oe`, `ø` with `o`, `đ` and `ð` with `d`, `ł` with `l`, `þ` with `th`, `ı` with `i`, and final sigma `ς` with `σ`.
  5. Apply NFD, remove every run of marks in the range U+0300 to U+036F that follows a Latin or Greek letter, then apply NFC. Other scripts keep their marks.
  6. Replace `&` with the word `and`, with a space on each side.
  7. Delete apostrophes and full stops, joining what they separated: `'`, `.`, U+0060, U+00B4, U+02BC, U+2018 and U+2019.
  8. Replace every run of characters that are not letters, digits or marks with one space.
  9. Trim spaces from both ends.

  `Example Cannery Workers' Union` becomes `example cannery workers union`, and `EXAMPLE TUNA`, `Éxample Tuna` and `Example-Tuna` all become `example tuna`. Matching by name is exact after these steps. Nothing here scores a near match.

## The matching order

1. **The store's domain** against `vendor` targets.
2. **A GTIN, a part number or a product ID** against product targets, and against the registry's product entries. A product entry leads to its brand and its category.
3. **The brand as text** against the registry's brand names, and from there against `brand` targets.
4. **The category** of the product entry against `category` targets.
5. **The brand** against `parent` targets, through the brands and domains each one lists. MoralCart adds no ownership data of its own.
6. **Reference lists**: for a list that names one in `x_refs`, the newest version of that reference list.

Every target that matches is returned as a match of its own, with its own action and path. One barcode can be on a list's product target with `block` and belong to a brand the same list targets with `avoid`. Both come back. Choosing between them would be a verdict.

Matching today is exact. Judging whether a title names a product is left to the agent, which has the name and the reasons in the file.

## What comes back for an item

```json
{
  "item": { "gtin": "09521001000116" },
  "resolved": { "brand": "mc:brand:example-tuna", "confidence": 0.97 },
  "matches": [
    {
      "list": "@example-ocean-watch/avoid-example-tuna",
      "version": "2026-11-22.1",
      "action": "block",
      "path": ["gtin listed on a product target"],
      "evidence_link_pct": 25,
      "publisher_tier": "verified_org",
      "compensation": { "received": false, "type": [] }
    },
    {
      "list": "@example-ocean-watch/avoid-example-tuna",
      "version": "2026-11-22.1",
      "action": "avoid",
      "weight": 0.7,
      "path": ["gtin -> mc:brand:example-tuna", "brand targeted directly"],
      "evidence_link_pct": 25,
      "publisher_tier": "verified_org",
      "compensation": { "received": false, "type": [] }
    },
    {
      "list": "@example-ocean-watch/avoid-example-tuna",
      "version": "2026-11-22.1",
      "action": "avoid",
      "weight": 0.7,
      "path": ["gtin -> mc:product:example-tuna-chunk-light", "product category 5813", "category targeted directly"],
      "evidence_link_pct": 25,
      "publisher_tier": "verified_org",
      "compensation": { "received": false, "type": [] }
    },
    {
      "list": "@example-ocean-watch/avoid-example-tuna",
      "version": "2026-11-22.1",
      "action": "avoid",
      "weight": 0.7,
      "path": ["gtin -> mc:brand:example-tuna", "brand listed on a parent target"],
      "evidence_link_pct": 25,
      "publisher_tier": "verified_org",
      "compensation": { "received": false, "type": [] }
    }
  ]
}
```

All four targets of the example list match this barcode, so four matches come back. This is case CHK-001 in `conformance/check.json`.

The cases give `resolved` as two lists of IDs, `brands` and `products`, because a name can belong to more than one brand. The single brand shown above is the MoralCart spec's own example.

| In a match | Meaning |
|---|---|
| `list`, `version` | The list and the version that was matched. |
| `action`, `weight` | The action and weight of the target that matched. They are the publisher's words, passed on. |
| `path` | The steps from the item to the target, in order. See "The steps of a path" below. |
| `target` | Proposed: the place of the target in the version's file, counted from 0. A path repeats no word a publisher wrote, so this is how an agent finds the target's name and reasons. |
| `compensation` | The list's own disclosure, repeated in every match so that an agent can show it beside the recommendation. |
| `evidence_link_pct` | The percent of the list's targets that carry a source link of their own. It counts links and says nothing about what they prove. |
| `publisher_tier` | How the publisher's account is verified. |

A match can also carry a mark. The names of these marks are proposed and not settled:

| Mark | When |
|---|---|
| `newer_than_pin` | The service matches against the newest version of a list. When the caller's pinned version does not hold this target, the match is marked, and the agent decides. buyer.md's rule is to take up a removal at once and to treat an addition as advice until the owner pins again. |
| `newer_than_file` | The match comes from a newer version of a reference list than the one the campaign's targets were written out from, so the published file does not contain it. |
| `review_passed` | The list's `review_by` has passed and its end date has not. |
| `status` | Present, as `negotiating`, when the publisher is in talks with the target. The match still comes back, and the agent decides. |

What does not come back at all:

- anything from a list after its end date. The end date itself is the last day it matches.
- a target after its own `expires`.
- a target whose status is `resolved` or `lifted`. A target's own status wins over its list's.
- anything from a version that was withdrawn. The newest version still served is used.

## The steps of a path

A path is a list of steps, from what the caller sent to the target that matched. Each step is one of the fixed phrases below. A step may carry one registry ID, one category ID, or one list with its version. It repeats no word a publisher wrote, such as a target's name: what a publisher said and what MoralCart worked out stay apart.

The wording is proposed. It is being settled between this repository and the service, and until it is, compare paths only if you adopt it. The MoralCart spec's own example words two of these steps differently.

How the item was resolved:

| Step | When |
|---|---|
| `gtin -> mc:product:<slug>` | The barcode belongs to a product entry. |
| `gtin -> mc:brand:<slug>` | The barcode leads to a brand, through its product entry. |
| `part number -> mc:product:<slug>` | The part number, within the brand the item names. |
| `product id -> mc:product:<slug>` | An ID in the item's `ids`. |
| `part number -> mc:brand:<slug>`, `product id -> mc:brand:<slug>` | As for a barcode: the brand of the product entry that was reached. |
| `brand name -> mc:brand:<slug>` | The item's brand, after the name steps. |
| `brand id -> mc:brand:<slug>` | The item named the brand by its MoralCart ID. |
| `merchant domain -> mc:brand:<slug>` | The store is the brand's own site. |
| `product category <id>` | The category of the product entry. |
| `brand listed in <list> <version>` | The brand is in the newest version of a reference list. |

How the target holds it:

| Step | Target |
|---|---|
| `gtin listed on a product target` | product |
| `part number listed on a product target` | product |
| `product id listed on a product target` | product |
| `product targeted by its registry id` | product |
| `brand targeted directly` | brand, by its registry ID |
| `brand targeted by name` | brand, with a name and no ID |
| `brand listed on a parent target` | parent |
| `domain listed on a parent target` | parent |
| `merchant domain listed on a vendor target` | vendor |
| `category targeted directly` | category, the product's own |
| `category under a targeted category <id>` | category, one above the product's own |
| `reference list of a parent target` | parent, for a brand its reference list gained later |

## What `follows` holds

The lists to check against. An agent that holds a buyer.md sends the entries of its `campaigns:` list as they are: `url`, `pin` and `mode`. A follow in `watch` mode is left out of matching.

Two more forms are proposed for the service, which buyer.md does not have. `{ "profile": "@handle" }` stands for every campaign list of that publisher. `{ "account": "@handle" }` stands for that account's public follows.

A list address can be anywhere on the web, and a matcher that holds the file matches it like any other. Whether the service itself reads a list it does not host is not decided. The test cases that depend on it say `"applies_to": "local"`.

## The cart summary

`check_cart` returns the result for each item, and counts:

```json
{
  "items": 4,
  "unresolved": 1,
  "matched": 3,
  "by_action": { "prefer": 2, "avoid": 1 },
  "by_list": [
    { "list": "@example-certified/support-certified-tuna", "items": 1 },
    { "list": "@example-mia/local-shops", "items": 1 },
    { "list": "@example-cannery-workers/avoid-example-foods", "items": 1 }
  ]
}
```

`unresolved` counts the items that led to no brand and no product entry. `matched` counts the items with at least one match. Proposed: in `by_action` an item counts once for each action it has a match with, as `by_list` counts items and not matches.

## How the calls are made

`check`, `check_cart` and the other calls that carry follows or items are sent as a POST with their parameters in the body. They have no GET form, so what a person follows or buys does not appear in an address. The request bodies are not kept.

## Matching can be wrong

A match is MoralCart's own statement that an item and a target meet, and it can be mistaken: a brand name shared by two businesses, a barcode entered wrongly. Each match carries its path so that an agent, and a person, can see how it was reached. Anyone may tell MoralCart that a match is wrong.

## Proposed, and not in the MoralCart spec as written

The reference matcher does these, and the test cases that rest on them are marked `proposed`:

- An item bought at a brand's own domain resolves to that brand. This is a last step: it applies only when the item names no brand and carries no product code that resolves, because a brand's own shop may sell other makers' goods.
- A brand target that carries only a name is matched by that name.
- A target past its own `expires` is left out while the rest of its list still matches. So is a target whose status is `resolved` or `lifted`, and so is everything from a withdrawn version.
- A brand that a reference list gains after a campaign was published matches the `parent` target written out from that reference list.
- A part number is looked up within the brands the item names, since a part number means something only next to its maker. Part numbers are compared without regard to case.
- A list file has no place for a part number yet. Until it has, a target lists one in `ids` under the maker's own domain, such as `{ "authority": "example-garden-tools.example", "id": "EXAMPLE-GT-0001" }`, and it matches an item of that maker with the same number.
- A store at a domain that a `parent` target lists matches that target.
- A category target covers the categories under it. The spec does not say so. Case CHK-110 reads it this way and says what the other reading returns.

Not covered at all yet: an item with a `url` and no `merchant`, a GS1 company prefix on a brand target, a product entry that gains a barcode after a list was published, a brand that a reference list of another kind of fact gains later, what the answer says about a follow that did nothing, and titles.

## The other calls

`resolve`, `alternatives`, `contradictions`, `changes` and the counts served beside a list have test cases too, in `conformance/`. The MoralCart spec gives each a line or two and no response shape, so `conformance/README.md` says what the cases fix and which of them are proposed. The same rule holds for all of them: they report what the lists and the registry say, and they rank nothing and choose nothing.

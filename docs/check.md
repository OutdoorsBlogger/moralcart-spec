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
  "merchant": "agloe-general.example",
  "brand": "Pelopium",
  "gtin": "09521001000116",
  "mpn": "PELOPIUM-0001",
  "ids": [{ "authority": "pelopium.example", "id": "chunk-light-5oz" }],
  "title": "Pelopium Chunk Light Tuna 5 oz",
  "url": "https://agloe-general.example/products/pelopium-chunk-light-tuna-5oz"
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
- **Domain.** Lower case, and reduced to the registrable domain by the Public Suffix List, with both of its sections. `www.agloe-general.example` and `agloe-general.example` are the same store.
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

  `Buss Island Cannery Workers' Union` becomes `buss island cannery workers union`, and `PELOPIUM`, `Pélopium` and `pelopium` all become `pelopium`. Matching by name is exact after these steps. Nothing here scores a near match.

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
  "resolved": { "brand": "mc:brand:pelopium", "confidence": 0.97 },
  "matches": [
    {
      "list": "@feamyng/avoid-pelopium-tuna",
      "version": "2026-11-22.1",
      "action": "block",
      "path": ["gtin listed on a product target"],
      "evidence_link_pct": 25,
      "publisher_tier": "verified_org",
      "compensation": { "received": false, "type": [] }
    },
    {
      "list": "@feamyng/avoid-pelopium-tuna",
      "version": "2026-11-22.1",
      "action": "avoid",
      "weight": 0.7,
      "path": ["gtin -> mc:brand:pelopium", "brand targeted directly"],
      "evidence_link_pct": 25,
      "publisher_tier": "verified_org",
      "compensation": { "received": false, "type": [] }
    },
    {
      "list": "@feamyng/avoid-pelopium-tuna",
      "version": "2026-11-22.1",
      "action": "avoid",
      "weight": 0.7,
      "path": ["gtin -> product entry", "product entry in category 5813", "category targeted"],
      "evidence_link_pct": 25,
      "publisher_tier": "verified_org",
      "compensation": { "received": false, "type": [] }
    },
    {
      "list": "@feamyng/avoid-pelopium-tuna",
      "version": "2026-11-22.1",
      "action": "avoid",
      "weight": 0.7,
      "path": ["gtin -> mc:brand:pelopium", "brand listed under the parent target Ilmenium Group"],
      "evidence_link_pct": 25,
      "publisher_tier": "verified_org",
      "compensation": { "received": false, "type": [] }
    }
  ]
}
```

All four targets of the example list match this barcode, so four matches come back. This is case CHK-001 in `conformance/check.json`.

| In a match | Meaning |
|---|---|
| `list`, `version` | The list and the version that was matched. |
| `action`, `weight` | The action and weight of the target that matched. They are the publisher's words, passed on. |
| `path` | The steps from the item to the target, in order. |
| `compensation` | The list's own disclosure, repeated in every match so that an agent can show it beside the recommendation. |
| `evidence_link_pct` | The percent of the list's targets that carry a source link of their own. It counts links and says nothing about what they prove. |
| `publisher_tier` | How the publisher's account is verified. |

A match can also carry a mark. The names of these marks are proposed and not settled:

| Mark | When |
|---|---|
| `newer_than_pin` | The service matches against the newest version of a list. When the caller's pinned version does not hold this target, the match is marked, and the agent decides. buyer.md's rule is to take up a removal at once and to treat an addition as advice until the owner pins again. |
| `newer_than_file` | The match comes from a newer version of a reference list than the one the campaign's targets were written out from, so the published file does not contain it. |
| `review_passed` | The list's `review_by` has passed and its end date has not. |

After its end date a list matches nothing.

## What `follows` holds

The lists to check against. An agent that holds a buyer.md sends the entries of its `campaigns:` list as they are: `url`, `pin` and `mode`. A list address can be anywhere on the web. A follow in `watch` mode is left out of matching.

## The cart summary

`check_cart` returns the result for each item, and counts:

```json
{
  "items": 4,
  "unresolved": 1,
  "matched": 3,
  "by_action": { "prefer": 2, "avoid": 1 },
  "by_list": [
    { "list": "@abacot/support-certified-tuna", "items": 1 },
    { "list": "@mountweazel/atlantis-local-shops", "items": 1 },
    { "list": "@buss-island-workers/avoid-ilmenium", "items": 1 }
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

- An item bought at a brand's own domain resolves to that brand.
- A brand target that carries only a name is matched by that name.
- A target past its own `expires` is left out while the rest of its list still matches.
- A brand that a reference list gains after a campaign was published matches the `parent` target written out from that reference list.
- A part number is looked up within the brands the item names, since a part number means something only next to its maker. Part numbers are compared without regard to case.
- A category target covers the categories under it.

Not covered at all yet: a target whose `status` is `resolved` or `lifted`, an item with a `url` and no `merchant`, a GS1 company prefix on a brand target, a product entry that gains a barcode after a list was published, and titles.

## The other calls

`resolve`, `alternatives`, `contradictions`, `changes` and the counts served beside a list have test cases too, in `conformance/`. The MoralCart spec gives each a line or two and no response shape, so `conformance/README.md` says what the cases fix and which of them are proposed. The same rule holds for all of them: they report what the lists and the registry say, and they rank nothing and choose nothing.

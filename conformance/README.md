# Fixed test cases

Lists, carts and the expected result for each, with IDs that do not change. A service, a library or an extension that works with MoralCart lists can run them against itself.

Every name in them is fiction, and every identifier comes from a range kept for examples (`NOTICE.md`).

## What is here

| File | Cases | What they fix |
|---|---|---|
| `check.json` | `CHK-` | What `check` and `check_cart` return for an item or a cart, given the lists followed and the day. The same cases serve a client that matches on the device. |
| `publish.json` | `PUB-` | Whether a list may be published on a given day, and by which rule it is refused. |
| `signing.json` | `SIG-` | Whether a file and the signature beside it verify with a publisher's keys. |
| `signals.json` | `SGN-` | A figure a host computes from a list file. |
| `library.json` | | Every list the cases use: its address, its name in a match, and each version with the day it was published. |
| `registry/` | | The registry as the cases know it: the example brands and products, one JSON object per line. |
| `keys.json` | | The example publishers' test keys. Public on purpose. |
| `signing/` | | Files for the signing cases: changed copies of a list, and `.sig` documents that must not verify. |

The list files themselves are the examples, in `examples/`.

## Fixed and proposed

Every case has a `status`.

- **`fixed`**: the result follows from the MoralCart spec as it is written. These are numbered from 001.
- **`proposed`**: the spec leaves the point open, and the case shows this repository's reading of it. Each says what it rests on in `basis`. These are numbered from 101, and a proposed case may change or go. Do not treat one as settled.

An ID is never reused. A case that turns out wrong is withdrawn and its number retired.

## Reading a check case

```json
{
  "id": "CHK-007",
  "status": "fixed",
  "title": "The store's domain against a vendor target, with www in front",
  "as_of": "2026-11-27",
  "follows": [{ "url": "https://moralcart.com/@mountweazel/atlantis-local-shops.json", "pin": "2026-11-20.1", "mode": "enforce" }],
  "items": [{ "merchant": "www.agloe-general.example", "title": "Tin opener" }],
  "expect": { "items": [{ "resolved": { "brands": [], "products": [] }, "matches": [ ... ] }] }
}
```

- `as_of` is the day the check runs. A list's newest version is the newest one published on or before that day (`library.json`), and expiry is judged against it.
- `follows` are entries as a buyer.md writes them.
- `items` are items as `docs/check.md` describes them.
- `expect.items` has one entry for each item, in the same order.
- `expect.summary`, when present, is the cart summary.

In an expected item:

- `resolved.brands` and `resolved.products` are the registry IDs the item's identifiers lead to. They are lists, because a name can belong to more than one brand. No case fixes a confidence number.
- `matches` is a set. Its order means nothing, and a result is right when it holds the same matches in any order.

In an expected match:

| Field | Compare it? |
|---|---|
| `list`, `version`, `action`, `weight` | Yes. `weight` is absent when the target has none. |
| `compensation` | Yes: `received` and `type`, and `disclosure_url` when the list gives one. Absent when the list carries no disclosure, as a file hosted elsewhere may not. |
| `newer_than_pin`, `newer_than_file`, `review_passed` | Yes, by meaning. Absent means false. The names are this repository's until the service settles its own. |
| `target` | The index of the target in the list file. It is there for a matcher that works from the file, and for people. The service's response does not have to carry it. |
| `path` | The steps from the item to the target. The spec shows two paths, and the wording of the rest is proposed here. Compare paths if you adopt the wording. The number of matches and everything above does not depend on it. |

Two more things every result must satisfy, whatever the case:

- **No field reads as a verdict.** Nothing named allow, deny, pass, fail or the like, at any depth.
- **`ref` comes back untouched** on the item it was sent with.

## Reading a publish case

`list` is a file in this repository. `patch`, when present, is a JSON Patch (RFC 6902) to apply to it first. `published` is the day of publication. The result is `{ "accepted": true }` or `{ "refused": [...] }` with the names of the rules that refuse it: `schema` for `schema/list/v1.json`, or a name from `docs/campaign-lists.md`. A list that fails the schema is refused by `schema` alone, since nothing further is checked. With `"match": "any"`, one of the named rules is enough.

## Reading a signing case

`file` is the list as served and `sig` the document served beside it. `publisher` names the entry in `keys.json` whose keys may be used. The result is `ok`, `bad_signature`, `unknown_key` or `malformed` (`docs/signing.md`).

## The registry rows

`registry/` holds what a matcher needs to know beyond the list files. These are the rows the registry build writes today. The snapshot's final format is not decided.

| File | Row |
|---|---|
| `brands.ndjson` | `slug`, `primary_name`, `wikidata_qid`, `trademark_verified`, and where the row came from. The ID is `mc:brand:<slug>`. |
| `brand_aliases.ndjson` | `brand`, `alias`, and `normalized`: the alias after the name steps of `docs/check.md`. |
| `brand_identifiers.ndjson` | `brand`, `type` (`domain` here), `value`, `meta`. |
| `products.ndjson` | `slug`, `brand`, `category` (a Google Product Taxonomy ID as a string, or null), `name`. The ID is `mc:product:<slug>`. A product entry sits one level above the variant. |
| `product_aliases.ndjson` | `product`, `alias`, `normalized`. |
| `product_identifiers.ndjson` | `product`, `type` (`gtin`, `part_number`, `upid` or `other`), `authority`, `value`, `label`. A variant is a row here: one size, one color. |
| `categories.ndjson` | `id`, `parent_id`. IDs of the Google Product Taxonomy, without its names. |

## Running them here

```bash
php tests/conformance.php
```

That runs every case against the reference code in `reference/php/`. It proves that the cases agree with each other and with the reference. `--fixed` runs only the fixed cases, and `--show CHK-001` prints what the reference returns for one case.

## What the cases do not cover yet

Counts of followers and co-signers, publisher verification, `resolve` on its own, `alternatives`, `contradictions`, `changes`, title matching, and the open points listed at the end of `docs/check.md`.

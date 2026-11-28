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
| `resolve.json` | `RSV-` | What one identifier leads to in the registry. |
| `contradictions.json` | `CTR-` | Where two followed lists disagree about the same target. |
| `changes.json` | `CHG-` | What happened to followed lists since a day: new versions, changes of status, and lists that reached their end date. |
| `alternatives.json` | `ALT-` | What the followed lists offer in place of an item. |
| `counts.json` | `CNT-` | Followers and co-signers of a list, split by how each account is verified. |
| `accounts.json` | | Stored follows and co-signs for the counting cases. Accounts are numbers and have no names. |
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
- `follows` are entries as a buyer.md writes them. Two more forms are proposed for the service: `{ "profile": "@handle" }` for every campaign list of a publisher, and `{ "account": "@handle" }` for an account's public follows, which are in `accounts.json` under `by_handle`.
- `applies_to`, when it says `local`, marks a case that holds for a matcher that has the list file, such as an agent or an extension. It follows a list that MoralCart does not host, and whether the service reads such a list is not decided. A case without it holds for both.
- `items` are items as `docs/check.md` describes them.
- `expect.items` has one entry for each item, in the same order.
- `expect.summary`, when present, is the cart summary.

In an expected item:

- `resolved.brands` and `resolved.products` are the registry IDs the item's identifiers lead to. They are lists, because a name can belong to more than one brand. A service may return each entry as an object with an `id` and a confidence: compare the IDs. No case fixes a confidence number.
- `matches` is a set. Its order means nothing, and a result is right when it holds the same matches in any order.

In an expected match:

| Field | Compare it? |
|---|---|
| `list`, `version`, `action`, `weight` | Yes. `weight` is absent when the target has none. |
| `compensation` | Yes: `received` and `type`, and `disclosure_url` when the list gives one. Absent when the list carries no disclosure, as a file hosted elsewhere may not. |
| `newer_than_pin`, `newer_than_file`, `review_passed` | Yes, by meaning. Absent means false. The names are this repository's until the service settles its own. |
| `status` | Yes. Present as `negotiating` when that is the status of the target, or of its list where the target has none. Absent otherwise. |
| `target` | The index of the target in the list file. It is there for a matcher that works from the file, and for people. The service's response does not have to carry it. |
| `path` | The steps from the item to the target, each a fixed phrase from the list in `docs/check.md`. The wording is proposed and is being settled with the service. Compare paths if you adopt it. The number of matches and everything above does not depend on it. |

Two more things every result must satisfy, whatever the case:

- **No field reads as a verdict.** Nothing named allow, deny, pass, fail or the like, at any depth.
- **`ref` comes back untouched** on the item it was sent with.

## Reading a publish case

`list` is a file in this repository. `patch`, when present, is a JSON Patch (RFC 6902) to apply to it first. `published` is the day of publication. The result is `{ "accepted": true }` or `{ "refused": [...] }` with the names of the rules that refuse it: `schema` for `schema/list/v1.json`, or a name from `docs/campaign-lists.md`. A list that fails the schema is refused by `schema` alone, since nothing further is checked. With `"match": "any"`, one of the named rules is enough.

## Reading the other cases

The MoralCart spec gives each of these calls a line or two and no response shape. The expected blocks are this repository's own shape for them, and the cases fix what is in the answer. Where a case goes beyond what the spec says, it is marked `proposed`.

- **`resolve`.** `query` holds one identifier: `text`, `gtin`, `mpn`, `id`, `domain` or `url`. The answer lists the brand IDs and product IDs it leads to, in any order, and the store's registrable domain where one was sent. A name can belong to several brands, and every one comes back. No case fixes a confidence number.
- **`contradictions`.** Each expected entry has `about`, the target the lists disagree on, and `positions`, one for each target that takes a side: the list, its version, the target's index, its action and weight. Two lists disagree when one asks to block or avoid and another asks to prefer. Entries and positions are sets. Nothing in an answer may say which side is right.
- **`changes`.** `since` and `as_of` are days. Events come oldest first, and each is compared on the fields the case gives: `list`, `type` (`new_version` or `expired`), `version`, `date`, and `status` with `from` and `to` when the new version changed it. For `expired`, `date` is the list's end date.
- **`alternatives`.** `item` is an item as `check` takes it. `named` are the alternatives a publisher wrote on a target that asks to block or avoid the item, passed on as written. `preferred` are brands and products a followed list asks to prefer and that the registry places in the item's own category. Both are sets, and nothing in an answer may rank them. Every case of this kind is proposed.
- **Counts.** `list` is a list's address. `followers` gives a figure for each level, `email`, `paid` and `verified_org`: a number, or the words `fewer than 5`. A figure below 5 must not leave as a number. `cosigners` gives a number for each level.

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

## Changes to cases

An ID keeps its meaning. When a case has to change, it is written down here.

| Day | Case | What changed |
|---|---|---|
| 2026-11-28 | CHK-103 | Its second item, on a list hosted elsewhere, moved to the new case CHK-108. |
| 2026-11-28 | CHK-017 | Marked `"applies_to": "local"`. Its expected result did not change. |
| 2026-11-28 | CHK-008, CHK-013, CHK-018, CHK-101, CHK-107 | Each match from a list whose status is `negotiating` now carries `"status": "negotiating"`. |
| 2026-11-28 | CHK-102 | The same result, read more narrowly: the store's domain leads to a brand only when the item names no brand and no product code that resolves. |
| 2026-11-28 | Paths | The steps follow one list of fixed phrases, in `docs/check.md`. |

## Running them here

```bash
php tests/conformance.php
```

That runs every case against the reference code in `reference/php/`. It proves that the cases agree with each other and with the reference. `--fixed` runs only the fixed cases, and `--show CHK-001` prints what the reference returns for one case.

## What the cases do not cover yet

Publisher verification, `search_lists`, `search_profiles`, `get_profile`, `get_list`, `snapshot`, title matching, and the open points listed at the end of `docs/check.md`.

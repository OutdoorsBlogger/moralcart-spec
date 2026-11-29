# MoralCart list spec

MoralCart lists are machine-readable lists that people and shopping agents can follow: avoid this, prefer that, and here is why. Anyone can publish one, a list can live at any address, and the buyer's own agent decides what to do with a match.

This repository holds the format, example lists, the rules for signing, and fixed test cases.

Status: a working draft. Version 1 is not frozen.

Where these files say "the MoralCart spec", they mean the service's own specification. Everything it says about lists, signing and matching is restated in `docs/`, so you need nothing else to build against this repository.

## Two kinds of list

- A **campaign list** takes a position on targets: brands, parent companies, sellers, product categories and products. **It is a buyer.md campaign file, format 0.2.** buyer.md is an open standard with its own project. MoralCart adds a few `x_` fields and some rules it checks when a list is published. `docs/campaign-lists.md` has both.
- A **reference list** states facts, such as which brands a company owns, and takes no position. **Its format is a draft: it may change, and nobody should build against it yet.** `docs/reference-lists.md`.

## What is here

| Path | What it is |
|---|---|
| `schema/list/v1.json` | The JSON Schema (draft 2020-12) that a list published on MoralCart must pass. Its public address is `https://moralcart.com/schema/list/v1.json`. |
| `schema/buyer-md/` | buyer.md's own campaign schema 0.2, copied unchanged, with its license. |
| `examples/lists/` | Example lists, laid out as their addresses are: publisher, list, version. Each has its signature beside it. |
| `examples/elsewhere/` | A campaign file as a person hosts it on their own site: valid buyer.md, with none of MoralCart's additions. |
| `examples/invalid/` | Lists that must not validate. `expected.json` gives the reason for each and the change that repairs it. |
| `docs/campaign-lists.md` | What MoralCart adds to a buyer.md campaign file, and what it checks at publish. |
| `docs/reference-lists.md` | The reference list format. Draft. |
| `docs/signing.md` | How a list is signed and checked: Ed25519 over the bytes of the file as served, with the signature beside the file. |
| `docs/buyer-md-binding.md` | How MoralCart fits with buyer.md. It defines no syntax of its own. |
| `docs/check.md` | The item an agent sends, how matching works, and what comes back. |
| `docs/platform-mapping.md` | How to fill an item from a platform's data, starting with UCP. |
| `conformance/` | Fixed test cases with stable IDs: lists, carts and the expected result for each. |
| `reference/php/` | Small reference code for the publish rules, signing, matching and the other read calls. It exists to prove the test cases. |
| `tests/` | The scripts that check all of the above. |

Every name in the examples is fiction. See `NOTICE.md`.

## The ideas behind the format

- **Data, not decisions.** A match says which list names an item, what that list's publisher asks for, and how the match was reached. Nothing in the format or in any result says allow or deny.
- **A list file holds only what its publisher wrote.** Follower counts, badges and the like are computed by a host and served beside the file.
- **A version never changes.** A correction, a renewal or a new status is a new version, and a buyer pins the version they accepted.
- **Every list has an end date,** at most 12 months after its version was published. A claim that nobody renews fades out.
- **Money is disclosed.** Every list says whether its publisher received anything from those it names.
- **No people as targets.** A target is a brand, a parent company, a seller, a category or a product.
- **Any address.** A campaign file on a publisher's own site is as followable as one on MoralCart.

## How the schema takes in buyer.md

`schema/list/v1.json` checks a campaign list in two steps: against buyer.md's campaign schema 0.2, and then against MoralCart's own rules. buyer.md's schema is embedded in the file unchanged, so one file is enough and nothing is fetched while validating. A test proves that the embedded copy and the copy in `schema/buyer-md/` are the same schema, and that the latter is the file buyer.md published.

MoralCart's rules only narrow the standard. Every example campaign list here is checked against both, and `examples/invalid/expected.json` says for each invalid example whether it is still a valid buyer.md file. That shows whose rule it breaks.

What a schema cannot check is listed by name in `docs/campaign-lists.md`: the 12 month limit, the order of the dates, GTIN check digits.

## Running the tests

Requires PHP 8.2 or later with the `intl`, `mbstring` and `sodium` extensions, and Composer.

```bash
composer install
```

```bash
composer test
```

Four scripts run:

| Script | What passes |
|---|---|
| `tests/schema.php` | Every example list validates, every invalid example fails and validates once repaired, and buyer.md's schema is taken in unchanged. |
| `tests/reference.php` | The reference code's handling of barcodes, domains, names and dates. |
| `tests/signing.php` | The signature beside every example list verifies, and is the signature of the file as it is now. |
| `tests/conformance.php` | Every fixed test case gives its expected result when run against the reference code. |

The validator is [opis/json-schema](https://opis.io/json-schema/), which supports draft 2020-12. Any validator for that draft should agree.

## History

The format changed before the first public release. The first two commits hold an earlier design, with its own list envelope and signatures over a canonical form of the JSON (RFC 8785). On 2026-11-27 the repository was rebuilt on buyer.md's campaign format 0.2, with signatures over the bytes of the file as served. The early commits are kept as a record. Nothing in them is current.

## License

The schema, the examples, the test cases and the code are under the MIT license (`LICENSE`). The prose is under CC BY 4.0 (`LICENSE-CC-BY-4.0`). Neither covers the MoralCart name. `NOTICE.md` has the details, and `CONTRIBUTING.md` says how to contribute.

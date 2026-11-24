# MoralCart list spec

MoralCart lists are machine-readable boycott, buycott, endorsement and reference lists that people and shopping agents can follow. Anyone can publish one, and a list can live at any URL. The purchaser's agent decides what to do with a match.

Status: draft. Version 1 is not frozen yet.

## What is here

| Path | What it is |
|---|---|
| `schema/list/v1.json` | The list format as a JSON Schema (draft 2020-12). Its public address is `https://moralcart.com/schema/list/v1.json`. |
| `examples/valid/` | Lists that validate: campaigns and reference lists. |
| `examples/invalid/` | Lists that must not validate. `expected.json` gives the reason for each one and the change that repairs it. |
| `examples/signed/` | Signed lists and the exact bytes their signatures cover. `expected.json` says which signatures verify and which do not. |
| `docs/signing.md` | How a list is signed and verified: Ed25519 over the RFC 8785 (JCS) canonical form. |
| `docs/buyer-md-binding.md` | How a buyer.md file names the lists a buyer follows. |
| `reference/php/` | Reference code for canonicalization and signatures, in plain PHP. |
| `tests/validate-examples.php` | Checks every example against the schema. |
| `tests/signing.php` | Checks the canonicalizer against `tests/jcs-vectors.json` and the signatures in `examples/signed/`. |

All names, brands, handles and identifiers in the examples are made up.

## The format in brief

One envelope serves two kinds of list.

- A **campaign** takes a stance (`exclude`, `avoid`, `prefer` or `support`) on targets. A target is a brand, a product, a merchant or a category. There is no target kind for people.
- A **reference** list states facts as assertions (`owned_by`, `certified_as`, `made_in`, `owner_identity`) and takes no stance. A campaign can point at a pinned version of a reference list with `target_refs` to take its subjects as targets.

Rules the schema enforces:

- `dates.expires` is required. A list without an expiry does not validate.
- `compensation` is required. A publisher with nothing to disclose writes `{"received": false}`.
- `stance` is required on campaigns and rejected on reference lists.
- Campaigns carry `targets` or `target_refs`. Reference lists carry `assertions`.
- A list file holds only what its publisher wrote. Counts, badges and other computed signals are served next to a list by its host, never inside it, so unknown members are rejected.

A list can carry its publisher's signature, so that a mirrored or self-hosted copy can still be checked. The signature is Ed25519 over the canonical JSON form (RFC 8785) of the list without its `signature` member. `docs/signing.md` has the rules and test vectors.

What a schema cannot check, and a host or agent has to check for itself:

- the check digit of a GTIN
- whether a merchant domain is a registrable domain
- whether the dates are in order
- whether a brand or category ID exists
- whether the signature verifies, and whether its key belongs to the publisher (see `docs/signing.md`)

The `format` keyword is an annotation by default in JSON Schema 2020-12, so every formatted value in the schema also has a `pattern`. A validator that does not assert formats still checks the shape of dates and URLs. It will not catch an impossible calendar day such as 2027-13-45.

## Running the tests

Requires PHP 8.1 or later and Composer.

```bash
composer install
```

```bash
composer test
```

`composer test` runs two scripts.

The schema test passes when every file in `examples/valid/` and `examples/signed/` validates, every file in `examples/invalid/` fails, and every invalid file validates once the repair recorded in `expected.json` is applied. The last step proves each invalid example fails for its stated reason and no other.

The signing test passes when the reference canonicalizer gives the expected form for every case in `tests/jcs-vectors.json`, the signing input of each signed example equals its `.jcs` file byte for byte, and each signature verifies or fails as `examples/signed/expected.json` says.

The validator is [opis/json-schema](https://opis.io/json-schema/), chosen because it supports draft 2020-12 and has no dependencies outside its own project. Any draft 2020-12 validator should give the same results.

Signature checks use PHP's sodium functions. On a PHP build without the sodium extension they come from [paragonie/sodium_compat](https://github.com/paragonie/sodium_compat), which `composer install` brings in as a development dependency. The canonicalizer itself needs neither.

## License

Not chosen yet. A `LICENSE` file will be added before the first public release.

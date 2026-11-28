# Licenses and notices

Copyright (c) 2026 MoralCart, LLC.

## Two licenses

| What | License | File |
|---|---|---|
| The schema, the example lists, the test cases and their fixtures, and all code: `schema/`, `examples/`, `conformance/` (except its `README.md`), `reference/`, `tests/`, `composer.json` | MIT | `LICENSE` |
| The prose: `README.md`, `CONTRIBUTING.md`, this file, everything in `docs/`, and `conformance/README.md` | Creative Commons Attribution 4.0 International (CC BY 4.0) | `LICENSE-CC-BY-4.0` |

To credit the prose, name "MoralCart" as the source and link to this repository.

## The name is not licensed

Neither license covers the MoralCart name or any MoralCart logo. You may say truthfully that your software reads or writes MoralCart lists, or that it passes these test cases. You may not use the name in a way that suggests MoralCart made, runs or endorses your product or your list.

## Material from others

- `schema/buyer-md/campaign-0.2.schema.json` is the campaign file schema of the buyer.md project, version 0.2, copied unchanged from that project at its tag `v0.3`. It is under the MIT license in `schema/buyer-md/LICENSE`. The same schema is embedded, unchanged, in `schema/list/v1.json` under `$defs.buyerMdCampaign02`.
- Category IDs in the examples are IDs of the Google Product Taxonomy. This repository carries the IDs and the links between them, and none of Google's category names. Google's own file is at `https://www.google.com/basepages/producttype/taxonomy-with-ids.en-US.txt`.
- `DCO` is the Developer Certificate of Origin 1.1, copyright The Linux Foundation and its contributors. It may be copied and distributed verbatim, and may not be changed.

## The examples are fiction

Every publisher, brand, company, shop, person and product in the examples and the test cases is made up, and so is everything said about them. Every domain ends in `.example`. Every barcode starts with `952`, a range GS1 keeps for demonstrations. The test signing keys in `conformance/keys.json` are public on purpose and must not be used for anything else.

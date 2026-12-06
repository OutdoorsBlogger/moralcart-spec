# Campaign lists

A campaign list takes a position on targets: avoid this brand, block this product, prefer this shop.

**A campaign list published on MoralCart is a buyer.md campaign file, format 0.2.** buyer.md is an open standard, and its campaign format is defined in `CAMPAIGN.md` of the buyer.md project. This document does not repeat it. It says what MoralCart adds and what MoralCart requires.

What MoralCart adds comes in three forms and no other:

1. **A rule checked at publish.** It narrows what the standard allows. A file that passes is still a valid buyer.md campaign file.
2. **An `x_` field.** buyer.md sets the `x_` prefix aside for extensions, and agents ignore the ones they do not know.
3. **Data served beside the file.** Counts and other computed figures are never written into a list file.

A campaign file hosted anywhere else only has to be a valid buyer.md campaign file. Anyone may follow it at its own address. The rules below are for lists that MoralCart publishes.

## An example

`examples/lists/example-ocean-watch/avoid-example-tuna/2026-11-22.1.json`, shortened:

```json
{
  "campaign_version": "0.2",
  "id": "01m81j18g0bwfvtt5d6gkhk8wv",
  "name": "Avoid Example Tuna",
  "publisher": {
    "name": "Example Ocean Watch",
    "url": "https://moralcart.com/@example-ocean-watch",
    "contact": "corrections@example-ocean-watch.example"
  },
  "version": "2026-11-22.1",
  "updated": "2026-11-22",
  "review_by": "2027-05-22",
  "status": "active",
  "summary": "Example Tuna has not said where or how its tuna is caught. ...",
  "exit_criteria": "Example Tuna publishes a sourcing policy that a third party has audited.",

  "targets": [
    {
      "type": "brand",
      "name": "Example Tuna",
      "identifiers": {
        "domains": ["example-tuna.example"],
        "ids": [{ "authority": "moralcart.com", "id": "mc:brand:example-tuna" }]
      },
      "action": "avoid",
      "weight": 0.7,
      "reasons": ["No published sourcing policy for its tuna."],
      "evidence": [{ "title": "...", "url": "https://example-ocean-watch.example/evidence/tuna-sourcing-2026", "date": "2026-10-03" }],
      "alternatives": [{ "name": "Better Example Tuna", "note": "Pole-and-line tuna." }],
      "expires": "2027-11-22"
    },
    {
      "type": "product",
      "name": "Example Tuna Chunk Light",
      "identifiers": { "gtins": ["09521001000116", "09521001000284"] },
      "action": "block",
      "expires": "2027-11-22"
    }
  ],

  "x_stance": "avoid",
  "x_expires": "2027-11-22",
  "x_tags": ["environment.overfishing", "labor"],
  "x_compensation": { "received": false, "type": [], "disclosure_url": null },
  "x_license": "CC-BY-4.0"
}
```

## The `x_` fields

On the list:

| Field | Required | Meaning |
|---|---|---|
| `x_stance` | yes | `block`, `avoid` or `prefer`: the list's main position, in buyer.md's own action words. It is for people, search and labels. Agents act on each target's `action`, and `x_stance` decides no purchase. |
| `x_expires` | yes | The list's end date, at most 12 months after the day the version is published. |
| `x_compensation` | yes | The publisher's disclosure of material connections to the targets: certification fees, memberships, affiliate income, payment for placement. `{ "received": false }` when there is nothing to disclose. With `"received": true`, `type` names at least one kind as a lower case identifier (suggested: `certification_fee`, `membership`, `affiliate`, `paid_placement`), and `disclosure_url` may link to a page that explains it. |
| `x_license` | yes | The license the publisher gives on the list's content: `CC0-1.0` or `CC-BY-4.0`. It sits in the file so that a copy states its own terms. |
| `x_tags` | no | Topic tags, for finding lists: lower case segments joined by dots, such as `environment.overfishing`. They decide no purchase. |
| `x_evidence` | no | Evidence for the list as a whole, as `{ title, url, date }`, the shape buyer.md gives a target's evidence. For people. Agents do not fetch it. |
| `x_refs` | no | The reference lists this list leans on, as `{ list, version }`: the address, and the version the targets were written out from. Agents do not fetch them. |
| `x_publisher_interests` | no | Plain-language statements of the publisher's own interests in the targets, such as being a competitor of one. |
| `x_campaign_url` | no | The campaign's own page on the publisher's site. For people. No agent fetches it to decide anything. |

On a target:

| Field | Required | Meaning |
|---|---|---|
| `x_source` | no | On a target that was written out from a reference list: `{ list, version }`, the list and the version it was taken from. |

A publisher who received something also says so in `summary`, as buyer.md asks. An agent that ignores every `x_` field still shows the summary.

Any other `x_` field is refused at publish. The fields above are the only ones MoralCart defines.

## What MoralCart requires of buyer.md's own fields

| Field | Rule |
|---|---|
| `id` | MoralCart's own ID for the list: a ULID in lower case, 26 characters. It is fixed when the list is first published and never changes. In MoralCart's API the same ID is written with a prefix, `mc:list:01m8...`. The file carries it without. |
| `publisher` | `name` and `url` are required. `url` is the publisher's profile address. `contact` is where to send a correction. |
| `version` | The day the version is published, with an optional counter: `2026-11-22` or `2026-11-22.1`. buyer.md treats it as an opaque string. |
| `review_by` | On or before `x_expires`. |
| `targets` | At least one, unless the list's `status` is `resolved` or `lifted`. |
| `targets[].type` | `brand`, `parent`, `vendor`, `category` or `product`. There is no type for a person. |
| `targets[].action` | Stated on every target, as buyer.md requires. |
| `targets[].expires` | Required on every target, on or before `x_expires`. |
| `offers`, `affiliate` | Refused. Both move money because of a list. |
| `signature` | Left out. buyer.md keeps this member for a mechanism of its own. MoralCart serves the signature beside the file (see `signing.md`). |
| `status` | `active`, `negotiating`, `resolved` or `lifted`, as buyer.md defines them. `draft` and `expired` are states of the service and are never written in a file. |

### Identifiers on a target

Identifiers sit where buyer.md puts them, inside `identifiers`. Only the keys buyer.md names are accepted.

| Target type | What it carries |
|---|---|
| `brand` | `domains`, `gs1_prefix`, `parent` (the name of the company the publisher says owns it), and `ids`. A brand in MoralCart's registry is named in `ids` as `{ "authority": "moralcart.com", "id": "mc:brand:<slug>" }`. |
| `parent` | `brands`: the brands the publisher says the company owns. `domains` may be listed too. At least one of the two is required, because a parent target is matched through what it lists. The list of brands is the publisher's own statement. MoralCart adds no ownership data of its own. |
| `vendor` | `domains`, at least one. A vendor is a seller, identified by its domains. |
| `category` | `taxonomy`, with at least one entry named `google`: the category's ID in the Google Product Taxonomy, as a string of digits. |
| `product` | `gtins`: one GTIN for each variant the target covers, such as each size. A registry product is named in `ids` as `{ "authority": "moralcart.com", "id": "mc:product:<slug>" }`. An ID from another catalog goes in `ids` under that catalog's domain. A product target may have no GTIN at all: a service, a subscription, a digital product. |

A GTIN is written as 14 digits, padded on the left with zeros, with a valid check digit. buyer.md allows 8 to 14 digits, and MoralCart checks the stricter form.

A domain is written bare and in lower case: `example-general-store.example`, with no scheme, path or port.

## Rules checked at publish that a schema cannot express

`schema/list/v1.json` checks everything above that a JSON Schema can. These rules need a calendar, arithmetic or the registry. Each has a name, which the test cases in `conformance/publish.json` use. `reference/php/PublishRules.php` implements the first nine.

| Name | Rule | Standing |
|---|---|---|
| `expires-max` | `x_expires` is at most 12 months after the day the version is published. The same limit holds for every publisher. | decided |
| `review-by-order` | `review_by` is on or before `x_expires`. | decided |
| `target-expires-order` | Each target's `expires` is on or before `x_expires`. | decided |
| `gtin-check-digit` | Every GTIN has a valid check digit. | decided |
| `date-invalid` | Every date is a real calendar day. | decided |
| `expires-past` | `x_expires` is after the day the version is published. | proposed |
| `updated-day`, `version-day` | `updated` is the day the version is published, and `version` starts with it. | proposed |
| `domain-not-registrable` | A domain is written as a registrable domain, such as `example-general-store.example` and not `shop.example-general-store.example`. | proposed |
| `source-not-in-refs` | Every `x_source` on a target is one of the list's `x_refs`, at the same version. | proposed |
| (no name yet) | A registry ID and a category ID exist. A referenced list exists at the version named. The publisher's address is the publisher's own. The file is at most 1 MB, and no member name appears twice in one object. | proposed |

"Proposed" marks a rule this repository suggests where the MoralCart spec is silent. It may change.

"12 months after" means the same day one year on. For a version published on 29 February it means 28 February of the next year (proposed).

MoralCart also applies content rules that no program settles alone: no private individuals, no personal details, and no negative list keyed to the protected characteristics of a business's owners. A positive identity list is allowed, and `examples/lists/example-chamber/example-islander-owned/` is one.

## What the host writes when a version is published

A publisher gives the host their list, and the host writes the file. These follow from the rules above:

- **Actions.** A target takes the list's `x_stance` unless the publisher gave it another action. The file states the action on every target.
- **Weights.** There is no weight on the list itself. A publisher may give one weight for the whole list when publishing, and it is written on each `avoid` and `prefer` target that has none of its own. buyer.md agents assume 0.5 for a target with no weight, so the number has to sit on the target to count.
- **Dates.** A target with no `expires` gets the list's `x_expires`. A list with no `review_by` gets its `x_expires`.
- **References.** A list that leans on a reference list names it in `x_refs`, and the reference is also written out as ordinary targets, each naming its source in `x_source`. An agent that reads only the file gets the list as it stood that day.
- **Products.** When a target names a registry product, the entry's GTINs are written into `identifiers.gtins`, so an agent that never calls MoralCart can still match.

A version never changes once it is published. A list is renewed, corrected or given a new status by publishing a new version.

## When a list ends

- Between `review_by` and `x_expires`, MoralCart still returns the list's matches and says that the review date has passed. buyer.md agents treat a list past its `review_by` as advice.
- After `x_expires`, MoralCart stops matching the list. It stays readable as history.
- Renewal is a new version with a later date. There is no limit on how often.

## Not decided yet

- Where a target's other names and part numbers go in the file. That is a question for the buyer.md project. Until it is answered, a part number can sit in `identifiers.ids` under the maker's own domain, which buyer.md 0.2 already allows (proposed).
- Whether a published file should carry buyer.md's optional `version_url`. The schema allows it.
- The core list of tags. The schema checks only how a tag is written.
- The suggested values of `x_compensation.type` are suggestions. The vocabulary is open.

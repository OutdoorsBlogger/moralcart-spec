# Reference lists

> **Draft. This format may change, and nobody should build against it yet.** It is published so that it can be read and questioned. Its review is still to come.

A reference list states facts and takes no position: who owns a brand, what a brand is certified as. A campaign list can lean on one. "Avoid the brands of this company" is a position. "These are the brands of this company" is a fact that many positions can share.

MoralCart publishes no reference list of its own and runs no ownership account. Facts of this kind come from publishers and from third parties, and each one is signed by whoever states it. The `@ownership` account in the examples stands for such a third party.

Reference lists are MoralCart's own format. buyer.md does not define them, and a buyer.md agent does not read them. A campaign that leans on a reference list has its targets written out at publish, so an agent needs only the campaign file (see `campaign-lists.md`).

## The envelope

`examples/lists/ownership/example-foods-group/2026-11-01.json`:

```json
{
  "$schema": "https://moralcart.com/schema/list/v1.json",
  "id": "mc:list:01m6bfp5g0565gq93tfp251z10",
  "type": "reference",
  "publisher": "moralcart.com/@ownership",
  "version": "2026-11-01",
  "title": "Brands owned by Example Foods Group",
  "summary": "The brands Example Foods Group owns, from its own annual report.",

  "assertions": [
    { "subject": "mc:brand:example-tuna", "predicate": "owned_by", "object": "mc:org:example-foods-group", "since": "2019", "source": "https://example-foods.example/annual-report-2025" }
  ],

  "reasons": { "tags": ["ownership"] },
  "evidence": [{ "url": "https://example-foods.example/annual-report-2025", "title": "Example Foods Group annual report 2025", "date": "2026-03-31" }],
  "status": "active",
  "dates": { "created": "2026-11-01", "expires": "2027-11-01" },

  "publisher_interests": [],
  "compensation": { "received": false, "type": [], "disclosure_url": null },
  "license": "CC0-1.0"
}
```

| Member | Required | Meaning |
|---|---|---|
| `$schema` | yes | `https://moralcart.com/schema/list/v1.json`. |
| `id` | yes | `mc:list:` and a ULID in lower case. |
| `type` | yes | `reference`. |
| `publisher` | yes | The publisher's profile address, as host and path with no scheme. |
| `version` | yes | The day the version is published, with an optional counter. |
| `title` | yes | A short title. |
| `summary` | no | A plain-language summary. |
| `assertions` | yes | At least one fact. See below. |
| `reasons.tags` | no | Topic tags. |
| `evidence` | no | Sources for the list as a whole. |
| `status` | yes | The state of the list. |
| `dates.created`, `dates.expires` | yes | `expires` is the list's end date, at most 12 months after the day the version is published. `dates.review_by` is optional. |
| `publisher_interests` | no | The publisher's own interests in the subjects. |
| `compensation` | yes | Disclosure of material connections, as on a campaign list. `{ "received": false }` when there is none. |
| `license` | yes | `CC0-1.0` or `CC-BY-4.0`. |

The file carries no signature. A reference list is signed the way a campaign list is, with the signature beside the file (`signing.md`).

## Assertions

An assertion is `{ subject, predicate, object }`, with an optional `since` (a year, a month or a day) and an optional `source` link.

| Predicate | Subject | Object |
|---|---|---|
| `owned_by` | A brand ID, `mc:brand:<slug>` | An organization ID, `mc:org:<slug>` |
| `certified_as` | A brand ID | A short lower case identifier, such as `pole_and_line` |
| `made_in` | A brand ID | A two-letter country code |
| `owner_identity` | A brand ID | A short lower case identifier |

## Known gaps, for the review

These are written down so that nobody mistakes the draft for a finished format.

- **Owner identity.** MoralCart accepts a statement about an owner's identity only on one of two grounds, which the publisher names: the owner declared it, or a named certification program certified it. Its values come from a small fixed vocabulary, and MoralCart infers nobody's identity. The envelope has no member for the grounds yet and no vocabulary, so no example uses this predicate.
- **Organization IDs.** `mc:org:<slug>` has no registry behind it. Today it is a label the publisher chooses.
- **Subjects.** A subject is a brand. There is no form yet for a product or a seller as a subject.
- **Mixed facts.** A campaign cannot use part of a reference list. A reference list should state one kind of fact.
- **`made_in`.** A country code cannot name the made-up places the examples use, so no example shows this predicate.
- **Status.** The envelope still lists `draft` and `expired` among its status values. On a campaign list those are states of the service and are never written in a file.
- **Field names.** A campaign list follows buyer.md's names (`name`, `updated`, `x_expires`). This envelope keeps older names (`title`, `dates.created`, `dates.expires`). Whether the two should meet is part of the review.

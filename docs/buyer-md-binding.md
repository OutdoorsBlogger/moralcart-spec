# buyer.md binding

Status: draft.

A buyer.md file is a plain Markdown file in which a buyer tells their shopping agents what they want. This document defines one section of that file, `## Campaigns`, which names the lists the buyer follows.

The binding is vendor-neutral. An entry is a URL, and any host can serve it. MoralCart is one host among many, and an agent does not need a MoralCart account or the MoralCart API to honor a buyer.md file.

## Example

```markdown
## Campaigns
- https://moralcart.com/@exampleoceans/avoid-tuna.json | mode: enforce | version: 2026-11-22.1
- https://moralcart.com/@examplelocal | mode: prefer
- https://example.org/lists/local-first.json | mode: watch
```

The first entry follows one list on MoralCart and pins a version. The second follows a MoralCart profile, which means every list that profile publishes. The third follows a list hosted somewhere else.

## Syntax

The section starts at a level 2 heading whose text is `Campaigns` and ends at the next heading of level 1 or 2, or at the end of the file. Match the heading text without regard to case.

Each Markdown list item in the section is one entry:

```
- <url> [ | <key>: <value> ]...
```

- Fields are separated by a vertical bar. Spaces around the bar and after the colon are optional.
- The first field is the URL. It must be an absolute `https` URL written out in full, not a Markdown link.
- Every later field is a `key: value` pair. Keys are lower case. The order of pairs does not matter.
- A parser ignores keys it does not know, so that keys can be added later.
- A parser skips an entry it cannot read, keeps going, and tells the buyer which entry was skipped.

Two keys are defined.

| Key | Values | When absent |
|---|---|---|
| `mode` | `enforce`, `prefer`, `watch` | Treated as `watch`. |
| `version` | A list version, such as `2026-11-22.1` | The agent uses the latest version. |

## The URL

The URL is one of two things.

**A list.** The URL returns a JSON document that validates against the list schema named in its `$schema` member (`https://moralcart.com/schema/list/v1.json`). On MoralCart a list URL ends in `.json`. A list can be a campaign or a reference list. The section is named for the common case, and both are allowed.

**A profile.** A MoralCart profile URL (`https://moralcart.com/@handle`) follows every list the profile publishes, including lists it publishes later. The `version` key does not apply to a profile entry and is ignored there. Publishers on other hosts are followed list by list.

An agent can tell which it has by fetching the URL as JSON and looking for the `$schema` member of a list.

## Modes

The mode says how much say the buyer gives a list. It is an instruction from the buyer to their own agent.

| Mode | Meaning |
|---|---|
| `enforce` | Apply the list as a rule. |
| `prefer` | Weigh the list as a preference when choosing between options. |
| `watch` | Report matches to the buyer. Do not change what is bought. |

What a match leads to depends on the list's `stance` together with the mode, and the decision stays with the agent and the buyer. A list and its host supply matches and the reasons behind them. They never supply an allow or deny verdict.

A list's `weight` is a suggestion from the publisher. The mode is the buyer's own setting and takes precedence over it.

## Versions

List versions are immutable. With `version` present, the agent uses that version and nothing newer, even when the publisher has released one. With `version` absent, the agent uses the latest version each time it syncs.

Every list has a required expiry date in `dates.expires`. An agent should stop applying a list after that date, whether or not the entry is pinned, and should tell the buyer so that they can pin a newer version or drop the entry.

## What an agent does with an entry

1. Fetch the URL. For a profile, fetch its list index and then each list.
2. Validate each list against the schema. Skip a list that does not validate.
3. If the list is signed, the agent can verify the signature against the publisher's public keys, as described in [signing.md](signing.md). This is what makes a mirrored or self-hosted copy trustworthy.
4. Check `status` and `dates.expires`.
5. Match the list against the items under consideration, then act according to the mode.

An agent can do all of this on the buyer's device. Nothing in the binding requires sending the buyer's cart, or the list of lists they follow, to any service.

## Import and export on MoralCart

MoralCart will read and write this section so that a buyer can move between a buyer.md file and a MoralCart account without loss. Import and export arrive with the MoralCart private beta and are not available yet. This section defines how they behave.

- **Import** turns each entry into a follow with the same mode and pinned version. Entries that point at other hosts are kept as they are. MoralCart accepts any list URL, not only its own.
- **Export** writes an account's follows as a `## Campaigns` fragment in the syntax above, ready to paste into a buyer.md file.

The MoralCart API will also accept a buyer.md URL wherever it accepts a set of follows, so an agent can pass the address of the file in place of listing the entries itself.

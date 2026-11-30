# How MoralCart uses buyer.md

buyer.md is an open standard: a file a person keeps that tells a shopping agent how they buy. It is not MoralCart's, and it is not shaped around MoralCart. MoralCart adapts to it.

This document defines no syntax. The syntax is buyer.md's, in `SPEC.md` and `CAMPAIGN.md` of the buyer.md project (version 0.3 of the spec, format 0.2 of the campaign file). This document says how the two fit together, so that someone who knows buyer.md knows what to expect from a list on MoralCart.

MoralCart is one host among many. A buyer.md accepts any campaign file address, and so does MoralCart.

## A buyer's file names the lists they follow

A buyer.md lists campaigns in its front matter. A list on MoralCart is named like any other:

```yaml
campaigns:
  - url: https://moralcart.com/@torca-watch/avoid-pelopium-tuna.json
    pin: "2026-11-22.1"
    mode: enforce
  - url: https://mountweazel.example/lists/atlantis-local-shops.json
    mode: advise
```

Everything in an entry is buyer.md's: `url`, `pin`, `pin_url`, `sha256`, `mode` and `expires`. Only `url` is required.

What that means on MoralCart:

| In the entry | On MoralCart |
|---|---|
| `url` | A list's address ends in `.json` and serves the newest version. What is served there is the publisher's own file, byte for byte. Nothing of MoralCart's is added to it. |
| `pin` | The list's `version`, such as `2026-11-22.1`. |
| `pin_url` | Each version has an address of its own that does not change, and it stays reachable. |
| `sha256` | Covers the file's bytes as served. A version's file does not change, so its hash does not either. The same bytes are what the publisher's signature covers (`signing.md`). |
| `mode` | `enforce` or `advise`, as buyer.md defines them. An entry with no pin, or with a pin the agent cannot obtain, is `advise` whatever its mode says. In the example above the second entry has no pin, so it can only be `advise`. |

The form of a version's own address on MoralCart is not fixed yet.

## What an agent can rely on in a MoralCart list

A list published on MoralCart is a valid campaign file, and it also meets the rules in `campaign-lists.md`. For an agent that knows only buyer.md, these are the ones that matter:

- **Every target states its `action` and carries an `expires`.** A list cannot go stale without saying so.
- **The list has an end date, `x_expires`, at most 12 months after the version was published.** `review_by` falls on or before it. buyer.md agents treat a list past its `review_by` as advice, so a list that is not renewed fades out with no update.
- **There are no `offers` and no `affiliate` block.**
- **Money is disclosed twice.** In `x_compensation`, for software, and in `summary`, which every agent shows.
- **Nothing in the file was computed by the host.** Follower counts and the like are served beside the file.
- **`x_` fields can be ignored,** as buyer.md says. An agent that reads them gains the disclosure, the license and the end date. None of them changes what a target means.

An agent applies buyer.md's own rules to a newer version: it takes up what was removed at once, and what was added waits until its owner pins again.

## Following without telling anyone

A buyer.md entry stays with its owner. The agent holds the file, fetches the list and matches on the device. MoralCart stores no such follow and counts none: what reaches it is an ordinary request for a public file. MoralCart calls this a silent follow. It is the default, and it needs no account.

A person who wants to be counted among a list's followers can store the follow on a MoralCart account instead. That is their choice each time.

## A stored follow and a buyer.md entry

MoralCart lets an account bring a buyer.md's entries in as stored follows, and write its stored follows out as a `campaigns:` fragment. Three things a stored follow can be have no place in a buyer.md, and each has a rule:

| On MoralCart | Written to a buyer.md as |
|---|---|
| A `watch` follow: the account hears about the list's changes, and no agent uses the list | Nothing. A `watch` follow is not written to a buyer.md. |
| A follow of the newest version, whatever it becomes | An entry with the `pin` of the version that is current on that day. buyer.md has no entry that follows the newest version: without a pin an entry is `advise`. |
| A follow of a publisher's whole profile | One entry for each of the publisher's lists. buyer.md has no entry for a whole publisher. |

## Asking MoralCart to check

An agent that would rather ask than match on the device sends MoralCart the entries from its `campaigns:` list, with the items to check (`check.md`). It does not send the buyer.md itself, or its address. MoralCart does not fetch a buyer's file.

## What buyer.md does not have

MoralCart needs a few things the standard leaves to each host. None of them asks anything of buyer.md.

| Need | How MoralCart meets it |
|---|---|
| A required end date for the whole list | `x_expires`, checked at publish |
| Disclosure of money as data | `x_compensation` and `x_publisher_interests` |
| A license on the list's content | `x_license` |
| Topic tags | `x_tags` |
| Lists of facts that campaigns can share | Reference lists, a separate format (`reference-lists.md`), written out as ordinary targets at publish |
| A signature | Served beside the file (`signing.md`) |
| Followers and other counts | Served beside the file, never in it |

# Signing

Every list version MoralCart publishes, campaign or reference, is signed with its publisher's key. A signature lets anyone check that a copy of a list, wherever it was found, is what its publisher put out.

Some of this document is decided and some is proposed. Each part says which.

## What is decided

- **The algorithm is Ed25519** (RFC 8032).
- **What is signed is the file: its bytes exactly as served.** If the server compresses the response, the bytes are those after the `Content-Encoding` is removed. These are the same bytes that the `sha256` of a buyer.md pin covers.
- **There is no canonical form.** The JSON is not parsed, sorted or rewritten before it is signed or checked. The same list written out again by a JSON library is a different file, and the signature does not fit it.
- **The signature is served beside the file,** at the version's address with `.sig` added.
- **The file itself carries no signature.** buyer.md keeps the `signature` member for a mechanism of its own, and MoralCart leaves it out.
- **A publisher's public keys are listed on their profile,** in the profile's JSON.
- **A mirror carries the file and its `.sig`.** Both are needed, and neither may be changed.

## The `.sig` document (proposed)

The MoralCart spec says where the signature is served. It does not yet say what is served there. This repository proposes a small JSON document:

```json
{"alg":"ed25519","key":"e7Rsd0evODU8QNX_Dk7m1P_fg_rRE-SY6lom4KeZFis","sig":"5tOR2cZlOzNp9zCS5Mwms2vSCL73h5Lwr89-tsPOiZuW3qCDi5wvwf1wM64FDJ_emlOlrxFBFylRjZSgJUTYCQ"}
```

| Member | Value |
|---|---|
| `alg` | `ed25519`. Any other value is refused. |
| `key` | The public key that made the signature: 32 bytes as base64url without padding, 43 characters. |
| `sig` | The signature: 64 bytes as base64url without padding, 86 characters. |

The document names the key itself and not a key ID, so a list can be checked for integrity with no further request. A key has exactly one spelling: no padding, and no stray bits in the last character. Keys can then be compared as text.

The bytes of the `.sig` document do not matter beyond what it says. It is parsed as JSON.

## Checking a list

1. Fetch the version's file and keep its bytes as they came.
2. Fetch the `.sig` document from the same address with `.sig` added.
3. Read the document. If it is not JSON, if `alg` is not `ed25519`, or if `key` or `sig` is not the right length in its one spelling, the result is **malformed**.
4. Look up the publisher's keys. If `key` is not one of them, the result is **unknown key**.
5. Verify the signature over the file's bytes with that key. If it does not verify, the result is **bad signature**.
6. Otherwise the list is as its publisher signed it.

Then read the file and check that its `id` and `version` are the ones you asked for. A signature proves who signed these bytes. It does not prove that the bytes are the version you wanted.

A signature says nothing about whether a list is true or fair. It says who published it.

`reference/php/Signature.php` does steps 3 to 5. The cases are in `conformance/signing.json`.

## Signing a list

1. Write the version's file. From here on its bytes do not change.
2. Sign those bytes with the publisher's secret key.
3. Publish the `.sig` document beside the file.

A change of one byte, even a space at the end, needs a new signature. A published version never changes, so in practice a change is a new version with its own file and its own `.sig`.

## Keys

- **Retired keys stay listed (proposed).** When a publisher changes their key, the old one stays on the profile, marked as retired. Without it, every version signed before the change would stop being checkable on the day of the change. Whether a retired key carries dates, and what a checker does with a key marked as compromised, is not written yet.
- **Publishers who host their own lists (open).** For a publisher on MoralCart the keys are on the profile. How a checker finds the keys of a publisher who hosts lists on their own domain is not decided. A key document at a well-known address on that domain is the likely answer. Until it is decided, a self-hosted list has no signature that MoralCart defines, and the `sha256` of a buyer.md pin is what protects a buyer from a changed file.

## The test keys

`conformance/keys.json` holds a key for each example publisher, with the seed it was made from. They are public on purpose, so that anyone can reproduce every signature in this repository. Ed25519 gives the same signature for the same key and bytes every time. Never use these keys for anything else.

## Mistakes this design avoids

- **Signing the parsed JSON.** Two programs rarely write the same JSON the same way. Signing the bytes means there is nothing to agree on.
- **Putting the signature in the file.** A file that holds its own signature has to be taken apart before it can be checked.
- **Trusting a key because the `.sig` names it.** The key has to be one the publisher lists. Step 4 is not optional.

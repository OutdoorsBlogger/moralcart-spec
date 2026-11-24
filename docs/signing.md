# Signing lists

Status: draft. Version 1 is not frozen yet.

A list can carry a signature from its publisher. A signed list can be copied, mirrored or hosted anywhere and still be checked: anyone can confirm that it is exactly what the holder of a given key signed.

## In short

| | |
|---|---|
| Algorithm | Ed25519 as defined in [RFC 8032](https://www.rfc-editor.org/rfc/rfc8032). The plain variant, with no prehash and no context. |
| Signed bytes | The list without its `signature` member, serialized with the JSON Canonicalization Scheme (JCS, [RFC 8785](https://www.rfc-editor.org/rfc/rfc8785)), as UTF-8. |
| Where it is stored | In the list itself, as the `signature` member. |

## The signature member

```json
"signature": {
  "alg": "ed25519",
  "key": "11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo",
  "sig": "1sAcHRoNYx0FoidFutSYEISEn-s0THSSxP6LsFgWLL8PKC2a0Y59MmqIlCWdd4_kcbtpBzrkMqmGOpF4i6U-Dg"
}
```

| Member | Value |
|---|---|
| `alg` | Always `ed25519`. |
| `key` | The public key that made the signature. 32 bytes, written as base64url ([RFC 4648 section 5](https://www.rfc-editor.org/rfc/rfc4648#section-5)) without padding: 43 characters. |
| `sig` | The signature. 64 bytes in the same encoding: 86 characters. |

Both values must use the one canonical spelling, in which the unused bits of the last character are zero. The last character of a key is therefore one of `AEIMQUYcgkosw048`, and the last character of a signature is one of `AQgw`. A key then has exactly one spelling and two keys can be compared as strings.

The schema makes `signature` optional. A host may refuse to publish an unsigned list, and an agent may refuse to follow one.

## What is signed

1. Take the list as a JSON object.
2. Remove the top-level `signature` member if there is one. Nothing else is removed or changed.
3. Serialize what is left with JCS.
4. The UTF-8 bytes of that text are the signing input. There is no prefix, no final line break and no separate hashing step.

Every other member is covered, including `$schema`. The signing input therefore always names the format and its version, so a signature made for a list cannot pass as a signature for anything else.

The file as stored or served does not have to be in canonical form. A publisher or a mirror may indent it or reorder its members. Signing and verifying both work from the parsed list, never from the bytes of the file.

## Canonical form

RFC 8785 has the complete rules. Applied to a list they come to this:

- No whitespace between tokens.
- The members of every object are sorted by name, at every depth. The order is by UTF-16 code unit. Every member name in version 1 is ASCII, so for a list this is plain byte order: `$schema` comes first, and upper case sorts before lower case.
- Arrays keep their order. Reordering `targets` changes the signing input.
- Strings are written as UTF-8. Only `"`, `\` and the control characters U+0000 to U+001F are escaped: as `\"`, `\\`, `\b`, `\t`, `\n`, `\f`, `\r`, and `\u00xx` in lower case for the rest. A slash is written as `/`. Text outside ASCII is written as is, not as `\u` escapes.
- Strings are not Unicode-normalized. `é` as one code point and `e` followed by a combining accent are different strings and give different signatures.
- Numbers are written the way ECMAScript writes them: the shortest digits that read back as the same double. `0.70` becomes `0.7` and `1.0` becomes `1`. The only number in a version 1 list is `weight`.
- `true`, `false` and `null` are written as is.

Two rules apply to the list before it is canonicalized (they come from I-JSON, [RFC 7493](https://www.rfc-editor.org/rfc/rfc7493)):

- No object may have two members with the same name. Many JSON parsers silently keep one of them, so a verifier has to check for this itself and reject the list.
- Every string must be valid Unicode. A lone surrogate is an error.

### Example

This list:

```json
{
  "$schema": "https://moralcart.com/schema/list/v1.json",
  "id": "mc:list:01JDA2P6X8D0F2H4K6M8R0T1W3",
  "type": "reference",
  "publisher": "lists.example.org",
  "version": "2026-11-01",
  "title": "Brands owned by Example Foods Group",
  "assertions": [
    {
      "subject": "mc:brand:example-tuna-co",
      "predicate": "owned_by",
      "object": "mc:org:example-foods-group",
      "since": "1992",
      "source": "https://example.org/filings/example-foods-group-annual-report-2025"
    }
  ],
  "status": "active",
  "dates": {
    "created": "2026-08-15",
    "expires": "2027-11-01"
  },
  "compensation": {
    "received": false
  },
  "license": "CC0-1.0"
}
```

has this signing input, which is one line of 553 bytes:

```
{"$schema":"https://moralcart.com/schema/list/v1.json","assertions":[{"object":"mc:org:example-foods-group","predicate":"owned_by","since":"1992","source":"https://example.org/filings/example-foods-group-annual-report-2025","subject":"mc:brand:example-tuna-co"}],"compensation":{"received":false},"dates":{"created":"2026-08-15","expires":"2027-11-01"},"id":"mc:list:01JDA2P6X8D0F2H4K6M8R0T1W3","license":"CC0-1.0","publisher":"lists.example.org","status":"active","title":"Brands owned by Example Foods Group","type":"reference","version":"2026-11-01"}
```

Signed with the test key below, it gets the `signature` member shown at the top of this page.

## Signing

1. Build the list without a `signature` member and validate it against the schema.
2. Compute the signing input.
3. Sign those bytes with the Ed25519 private key.
4. Add the `signature` member with `alg`, the public key and the signature.

A signature belongs to one version of a list. Any change, including a change to `version` or `dates`, changes the signing input and needs a new signature.

## Verifying

1. Parse the file as JSON. Reject it if any object has duplicate member names.
2. Validate the list against the schema. This also checks the shape of the `signature` member.
3. Decode `key` and `sig`. They must come to 32 and 64 bytes.
4. Compute the signing input.
5. Verify the signature over those bytes with the key.
6. Check that the key belongs to the publisher the list names. See the next section.
7. Check `dates.expires` as for any other list. A signature does not make an expired list current.

## Whose key is it

A signature that verifies proves one thing: the holder of `signature.key` signed exactly these contents. It does not prove that the key belongs to the publisher named in `publisher`. Anyone can create a key and sign a list that names any publisher.

A verifier therefore has to learn the publisher's keys from somewhere other than the list, and check that `signature.key` is one of them.

- For a publisher on MoralCart (`moralcart.com/@handle`), the profile will list the publisher's public keys in its JSON form. Profiles arrive with the MoralCart private beta and are not available yet.
- For a publisher hosted elsewhere, this draft does not yet say where the keys are published.

Until the key has been checked this way, treat a valid signature as proof that the list was not altered, and nothing more.

A signature also does not say that the claims in a list are true, or that the list is the latest version. An old version stays validly signed forever. Agents should follow the version and expiry rules whether or not a list is signed.

## Test vectors

The folder `examples/signed/` holds four lists and what to expect from each. They are signed with the test key from RFC 8032 section 7.1 (TEST 1). Its private half is public knowledge. Never accept this key for a real list.

| | |
|---|---|
| Private key (seed), hex | `9d61b19deffd5a60ba844af492ec2cc44449c5697b326919703bac031cae7f60` |
| Public key, hex | `d75a980182b10ab7d54bfed3c964073a0ee172f3daa62325af021a68f707511a` |
| Public key as written in `signature.key` | `11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo` |

| List | Expected result |
|---|---|
| `campaign-avoid-signed.json` | Verifies. The signing input is `campaign-avoid-signed.jcs`: 1,097 bytes, SHA-256 `e5e9ef4a8c61652e1f59ef8f86d4db18b3130b25fd4609d66e4ee95505a65c6a`. It contains text outside ASCII, a line break inside a string and a `weight`. |
| `reference-ownership-signed.json` | Verifies. The signing input is `reference-ownership-signed.jcs`: 553 bytes, SHA-256 `c297fc8ccfc86698c33a5ecb3aa2acd7e9f970da9d86d1f7712c982964f980d5`. |
| `tampered-after-signing.json` | Does not verify. The title was changed after the list was signed. |
| `signed-file-bytes.json` | Does not verify. The signature was made over the bytes of the file as written, not over the canonical form. |

Each `.jcs` file holds the exact signing input and has no final line break. `expected.json` in the same folder gives the table above in machine-readable form.

`tests/jcs-vectors.json` holds 43 canonicalization cases, each with an input and the expected canonical form. They include the samples and the number table from RFC 8785.

## Reference code

| File | What it does |
|---|---|
| `reference/php/Jcs.php` | RFC 8785 canonicalization in plain PHP, with no extensions needed. |
| `reference/php/ListSignature.php` | Computes the signing input, signs and verifies. Signing and verifying use the sodium functions. |
| `tests/signing.php` | Runs both against the vectors above. |

Ed25519 signatures are deterministic. An implementation that signs either `.jcs` file with the test key must produce exactly the signature stored in the matching list.

## Common mistakes

- Signing the bytes of the file. Indentation and member order are free, so those bytes are not stable. See `signed-file-bytes.json`.
- Leaving the `signature` member in place, for example with an empty `sig`, when computing the signing input. The member is removed entirely.
- A JSON library that escapes more than JCS allows. Common defaults escape `/` as `\/`, write text outside ASCII as `\u` escapes, or escape U+2028 and U+2029. PHP's `json_encode()` does all three unless told otherwise.
- Number output that depends on a runtime setting. In PHP, a `serialize_precision` other than `-1` can write `0.7` as `0.69999999999999996`.
- Sorting member names with a comparison that follows a locale or ignores case.
- Parsing into a structure that cannot tell `{}` from `[]`, such as PHP associative arrays.
- Base64 with padding, or with `+` and `/` in place of `-` and `_`.

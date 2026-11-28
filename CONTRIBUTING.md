# Contributing

Thank you for looking. A correction to an example, a test case that shows a gap, a clearer sentence: all are welcome.

## Before you start

- A change to the format itself is a decision, not a patch. Open an issue first and say what you need and why. The same goes for a new test case that fixes behavior the documents leave open.
- Campaign lists follow the buyer.md standard. A change to what a campaign file may hold belongs to that project. This repository only says what MoralCart adds and requires.
- Examples use the names and number ranges already in the examples. Please do not bring in a real brand, company, person, shop, domain or barcode, and do not make up a new name. A name that sounds invented is often somebody's trademark.

## Run the tests

```bash
composer install
```

```bash
composer test
```

All four scripts have to pass. If you change an example list, sign the examples again:

```bash
php tests/signing.php --write
```

## Sign off your commits

Every commit from outside MoralCart carries a sign-off line. It states that you wrote the change, or otherwise have the right to submit it under this repository's licenses. The full statement is the Developer Certificate of Origin 1.1, in the file `DCO`.

The line goes at the end of the commit message, with your real name and an address you can be reached at:

```
Signed-off-by: Your Name <you@your-domain.example>
```

`git commit -s` adds it for you. A pull request with a commit that lacks the line waits until the line is there.

## What your contribution is licensed under

Code, schema, examples and test cases: MIT. Prose: CC BY 4.0. `NOTICE.md` says which files are which. Neither license covers the MoralCart name.

# input/contract — local slot for the contract PDF (not tracked)

The contract PDF is **not committed**: it is a client document and this repository does not
redistribute it. `*.pdf` in this directory is ignored by git (`.gitignore`), so nothing placed
here can be committed by accident.

The directory exists so the re-extraction procedure in
[`../../docs/contract/contract-source.md`](../../docs/contract/contract-source.md) §5 has the
working location it documents.

| | |
|---|---|
| Expected file name | `1-قرارداد-دکولایف-۹۰م-ویرایش.pdf` |
| Size | 475,560 bytes |
| Pages | 11 |
| SHA-256 | `9685608e40947d5a9a859a444419d5d87b4b4367dccd6ebebfb20c6ed1f288a2` |

The committed source of truth for clause text is
[`../../docs/contract/contract-extracted-text.txt`](../../docs/contract/contract-extracted-text.txt).
A PDF that does not match the hash above is a different document — record it in
`contract-source.md` rather than replacing the extraction silently.

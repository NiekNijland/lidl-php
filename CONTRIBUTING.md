# Contributing

Contributions are welcome. Before opening a pull request run `composer codestyle` (Rector, Pint, PHPStan level 8 with strict rules) and `composer test`; see [docs/testing.md](docs/testing.md).

- Include a regression test for every bug fix and update the Markdown examples when the public API changes.
- Follow the conventions in [AGENTS.md](AGENTS.md): `declare(strict_types=1)`, readonly value objects, one error type (`LidlException`) with a `Reason`, no suppressions without a reason.
- Keep the wire details exact, and stay anonymous and read-only. Do not add a login, a write, a search or paging request, or any way around a block or bot challenge. Page paths must stay inside the guard patterns.
- `golden/` is shared with the other language ports and must stay byte-identical. Change it only for an intended change, with `composer golden`, and say so in the pull request.
- Never commit the Lidl store API key, real personal data or credentials. Tests use fake keys such as `test-key-000000000000000000000000`. Fixtures are public captures and must not be edited or re-recorded in a pull request.
- Error messages must never contain the store key, response bodies, headers or URLs with secrets.
- Do not add comments that restate code, and no em-dashes in text.

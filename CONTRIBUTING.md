# Contributing to the fakturirane.bg SDKs

Thank you for your interest in the official fakturirane.bg SDKs. This document explains who may contribute, how
contributions are reviewed, and the standards every change must meet.

## Who may open pull requests

At this time, **only approved contributors may open pull requests** in this repository. Approval is granted by the
fakturirane.bg team at its discretion.

Everyone else is welcome to:

- report a bug or request a feature by opening an issue;
- ask a question about using an SDK by opening an issue.

Pull requests from accounts that are not approved contributors are closed without review.

To request contributor access, open an issue describing the change you would like to make and your experience with
the relevant SDK language.

## Where changes belong

Each SDK is generated from the OpenAPI specification of the fakturirane.bg API (`spec/v2.json`), which is copied from
the main repository and is never edited by hand here.

- **Generated code** (the generated directory of each package) is never edited by hand. A change to the API contract
  belongs in the fakturirane.bg API itself; the SDKs are then regenerated.
- **Hand-written code** (the client wrappers, retries, operation keys, error types, tests, documentation and tooling)
  is where contributions are accepted.
- Behavior shared by all SDKs (for example the retry policy or operation-key handling) must stay consistent across
  every language. A change to one SDK's behavior must be made in every SDK, or the pull request must explain why it
  does not apply.
  The shared policy is described in [AGENTS.md](AGENTS.md#shared-client-behavior).

## Use of AI-generated code

AI tools may be used to help write a contribution. The contributor remains fully responsible for it:

- **AI-generated code must always be reviewed in detail by the contributor before the pull request is opened.** The
  contributor must understand, and be able to explain, every line they submit.
- Generated output must be verified against the actual SDK code, the API specification and the tests. Invented APIs,
  options or behavior are treated as defects.
- The pull request must state whether AI tools were used and confirm that the contributor reviewed the result.

Submitting AI output that has not been reviewed counts as a poorly implemented pull request under the policy below.

## Pull request requirements

Every pull request must:

1. Address one coherent change and reference the issue it resolves.
2. Pass every check locally before it is opened: formatting, linting, static analysis or type checking, tests, and
   `generate --check` for every SDK it touches.
3. Include tests for every behavior it adds or changes.
4. Update the affected README files and the changelog when users are affected.
5. Follow [Conventional Commits](https://www.conventionalcommits.org/) for commit messages; the commit hooks enforce
   this.
6. Complete the pull request template in full.

## Contributor conduct and removal of access

Reviewing pull requests takes the team's time. To keep that time well spent:

- A pull request is considered **unjustified** when it has no clear purpose, duplicates existing work, ignores the
  scope described in its issue, or was opened without an agreed issue.
- A pull request is considered **poorly implemented** when it fails the required checks, lacks tests, does not follow
  this guide, or contains unreviewed AI-generated code.

**After five unjustified or poorly implemented pull requests, the fakturirane.bg team reserves the right to revoke the
contributor's access**, with or without prior notice. The team may also revoke access at any time for conduct it
considers harmful to the project or its users.

## Security issues

Do not report security vulnerabilities in public issues or pull requests. Contact the fakturirane.bg team privately
through the support channels listed at https://fakturirane.bg.

## License

By contributing, you agree that your contributions are licensed under the [MIT License](LICENSE) that covers this
repository.

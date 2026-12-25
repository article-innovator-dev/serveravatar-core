# Fork tools

This repository is an unchanged copy of [ServerAvatar Core](https://github.com/srvrsoorg/serveravatar-core) (AGPL-3.0).
Do not change the `main` and `stable` branches or the version tags. Our own code belongs in Article Innovator.

This branch (`fork-tools`) holds only two tools:

- `.github/workflows/new-release.yml` looks for a new original release each day. It opens an issue with the list of changes. It does not copy code.
- `approve.sh` copies one reviewed release into this fork. Our panels offer an update only after this step.

## How to approve a release

1. Read the issue and the changes.
2. Run `./approve.sh v8.0.4` with the correct version.
3. Update the panel of the smaller server first.
4. Update the other server after one day without problems.

Do not use the "Sync fork" button. It copies code without a review.

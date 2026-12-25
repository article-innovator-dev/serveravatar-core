#!/usr/bin/env bash
# Copies one reviewed original release into our fork. Run it after the review.
set -euo pipefail
UP=srvrsoorg/serveravatar-core; US=article-innovator-dev/serveravatar-core
tag="${1:-}"; [[ "$tag" =~ ^v[0-9]+(\.[0-9]+){1,3}$ ]] || { echo "Usage: $0 v8.0.4"; exit 2; }
[ "$(gh api "repos/$UP/releases/tags/$tag" --jq '(.draft or .prerelease)|not')" = true ] || { echo "$tag is not a final original release"; exit 1; }
d=$(mktemp -d); trap 'rm -rf "$d"' EXIT
git init -q --bare "$d"; g() { git -C "$d" -c credential.helper= -c credential.helper='!gh auth git-credential' "$@"; }
g fetch -q "https://github.com/$UP.git" "refs/tags/$tag:refs/tags/$tag"
g fetch -q "https://github.com/$US.git" "refs/heads/stable:refs/heads/old-stable" "refs/heads/main:refs/heads/old-main"
new=$(g rev-parse "$tag^{commit}")
[ "$(gh api "repos/$UP/commits/$tag" --jq .sha)" = "$new" ] || { echo "the tag does not match the original"; exit 1; }
for b in old-stable old-main; do g merge-base --is-ancestor "$b" "$new" || { echo "$tag does not follow our $b"; exit 1; }; done
echo "$(g rev-parse --short old-stable) -> $(g rev-parse --short "$new") ($tag)"
g push -q "https://github.com/$US.git" "refs/tags/$tag" "$new:refs/heads/main" "$new:refs/heads/stable"
if ! gh api "repos/$US/releases/tags/$tag" --silent 2>/dev/null; then
  gh api "repos/$UP/releases/tags/$tag" --jq '.body // ""' > "$d/notes.md"
  gh release create "$tag" -R "$US" --verify-tag --latest --title "$tag" --notes-file "$d/notes.md"
fi
echo "Approved. Our panels now offer $tag."

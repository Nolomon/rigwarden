#!/bin/bash
# Print and validate a phase's stacked branches, bottom to top.
# Usage: stack.sh <phase-number> [base-ref]
# Changes nothing except remote-tracking refs (git fetch).
set -euo pipefail

fail() {
  echo "STOP: $*" >&2
  exit 1
}

phase="${1:-}"
[[ "$phase" =~ ^[0-9]+$ ]] || fail "give a phase number, for example: stack.sh 1"

cd "$(git rev-parse --show-toplevel)"
[ -z "$(git status --porcelain)" ] || fail "the working tree has uncommitted or untracked files"

git fetch --quiet origin || echo "WARNING: could not fetch origin; the base may be out of date"

default_base="$(git symbolic-ref --quiet --short refs/remotes/origin/HEAD)" ||
  fail "origin's default branch is unknown; run: git remote set-head origin --auto"
# The review's own fix branch isn't part of the work being reviewed.
branches="$(git for-each-ref --sort=refname --format='%(refname:short)' "refs/heads/phase$phase/" |
  grep -v -- '-review-fixes$' || true)"
[ -n "$branches" ] || fail "no local branches match phase$phase/*"
first="$(printf '%s\n' "$branches" | head -n 1)"
top="$(printf '%s\n' "$branches" | tail -n 1)"

# Without an explicit base, a phase stacked on an unmerged earlier phase is
# reviewed against that phase's highest branch (its review fixes included).
base="${2:-}"
if [ -z "$base" ]; then
  base="$default_base"
  below="$(git for-each-ref --format='%(refname:short)' 'refs/heads/phase*/**' |
    { grep -v -- "^phase$phase/" || [ $? -eq 1 ]; } | sort -V | while IFS= read -r other; do
      if git merge-base --is-ancestor "$other" "$first" &&
        ! git merge-base --is-ancestor "$other" "$default_base"; then
        echo "$other"
      fi
    done | tail -n 1)"
  [ -z "$below" ] || base="$below"
fi
git rev-parse --verify --quiet "$base^{commit}" >/dev/null || fail "base '$base' does not exist"

[ "$(git rev-parse HEAD)" = "$(git rev-parse "$top")" ] ||
  fail "check out the top branch first: git switch $top"

# Another phase's branch below this stack must already be part of the base.
while IFS= read -r other; do
  [ -n "$other" ] || continue
  case "$other" in "phase$phase/"*) continue ;; esac
  if git merge-base --is-ancestor "$other" "$first" &&
    ! git merge-base --is-ancestor "$other" "$base"; then
    fail "$other is below this stack but not in $base; merge that phase first, or pass its top branch as the base"
  fi
done <<EOF
$(git for-each-ref --format='%(refname:short)' 'refs/heads/phase*/**')
EOF

echo "phase: $phase"
echo "base: $base $(git rev-parse "$base")"
echo "top: $top $(git rev-parse "$top")"
echo "security-review base: $default_base $(git rev-parse "$default_base")"
echo
echo "PR layers (review in this order):"

parent="$base"
while IFS= read -r branch; do
  git merge-base --is-ancestor "$parent" "$branch" ||
    fail "$branch does not contain the tip of $parent; restack it first"
  [ "$(git rev-parse "$parent")" != "$(git rev-parse "$branch")" ] ||
    fail "$branch has no commits beyond $parent"

  echo "- $branch"
  echo "  range: $parent...$branch"
  echo "  commits: $(git rev-parse "$parent") $(git rev-parse "$branch")"
  echo "  size without lockfile:$(git diff --shortstat "$parent...$branch" -- . ':!package-lock.json' ':!composer.lock')"

  remote="refs/remotes/origin/$branch"
  if ! git rev-parse --verify --quiet "$remote" >/dev/null; then
    echo "  WARNING: not pushed"
  elif [ "$(git rev-parse "$remote")" != "$(git rev-parse "$branch")" ]; then
    echo "  WARNING: differs from origin, so the PR does not match this review"
  fi
  parent="$branch"
done <<EOF
$branches
EOF

echo
echo "whole phase: $base...$top"

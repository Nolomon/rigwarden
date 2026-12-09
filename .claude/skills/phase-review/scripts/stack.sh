#!/bin/bash
# Print and validate a phase's stacked branches, bottom to top, and say which
# layers an earlier complete review already covered.
# Usage: stack.sh <phase-number> [base-ref]
#        stack.sh --record <phase-number> [base-ref]
# Changes nothing except remote-tracking refs (git fetch). With --record, it
# also adds every layer below the top, and the review's own fix branch above
# it, to .reviews/phase-<N>.reviewed.
set -euo pipefail

fail() {
  echo "STOP: $*" >&2
  exit 1
}

record=""
if [ "${1:-}" = "--record" ]; then
  record=1
  shift
fi

phase="${1:-}"
[[ "$phase" =~ ^[0-9]+$ ]] || fail "give a phase number, for example: stack.sh 1"

cd "$(git rev-parse --show-toplevel)"
[ -z "$(git status --porcelain)" ] || fail "the working tree has uncommitted or untracked files"

git fetch --quiet origin || echo "WARNING: could not fetch origin; the base may be out of date"

default_base="$(git symbolic-ref --quiet --short refs/remotes/origin/HEAD)" ||
  fail "origin's default branch is unknown; run: git remote set-head origin --auto"
all_branches="$(git for-each-ref --sort=refname --format='%(refname:short)' "refs/heads/phase$phase/")"
[ -n "$all_branches" ] || fail "no local branches match phase$phase/*"
# The top is the highest branch that isn't a review's fix branch. An earlier
# review's fix branch below it is part of the phase, so it's a layer too.
top="$(printf '%s\n' "$all_branches" | { grep -v -- '-review-fixes$' || true; } | tail -n 1)"
[ -n "$top" ] || fail "phase$phase has only review-fixes branches"
branches="$(printf '%s\n' "$all_branches" | awk -v top="$top" '{ print } $0 == top { exit }')"
# This review's own fix branch, if it has made one yet, sits right above the top.
fixes="$(printf '%s\n' "$all_branches" | awk -v top="$top" 'found { print } $0 == top { found = 1 }' |
  { grep -- '-review-fixes$' || true; } | head -n 1)"
first="$(printf '%s\n' "$branches" | head -n 1)"

reviewed_file=".reviews/phase-$phase.reviewed"

# A layer's fingerprint is the patch-id of its own diff, the same fingerprint
# the phase gate uses, so a rebase that changes no code keeps it.
fingerprint() {
  local id
  id="$(git diff --no-color --no-ext-diff "$1" "$2" | git patch-id --stable | cut -d ' ' -f 1)"
  echo "${id:-empty}"
}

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

if [ -z "$record" ]; then
  [ "$(git rev-parse HEAD)" = "$(git rev-parse "$top")" ] ||
    fail "check out the top branch first: git switch $top"
fi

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
covered=1
fingerprints=""
reviewed_count=0
first_unreviewed=""
last_reviewed=""
while IFS= read -r branch; do
  git merge-base --is-ancestor "$parent" "$branch" ||
    fail "$branch does not contain the tip of $parent; restack it first"
  [ "$(git rev-parse "$parent")" != "$(git rev-parse "$branch")" ] ||
    fail "$branch has no commits beyond $parent"

  echo "- $branch"
  echo "  range: $parent...$branch"
  echo "  commits: $(git rev-parse "$parent") $(git rev-parse "$branch")"
  echo "  size without lockfile:$(git diff --shortstat "$parent...$branch" -- . ':!package-lock.json' ':!composer.lock')"

  # A layer counts as reviewed only if every layer below it does too, since a
  # change underneath can change what the code above it does.
  id="$(fingerprint "$parent" "$branch")"
  fingerprints="$fingerprints$id"$'\n'
  if [ -n "$covered" ] && [ -f "$reviewed_file" ] && grep -qxF "$id" "$reviewed_file"; then
    echo "  reviewed: yes, by an earlier complete review"
    reviewed_count=$((reviewed_count + 1))
    last_reviewed="$branch"
  else
    covered=""
    [ -n "$first_unreviewed" ] || first_unreviewed="$branch"
    echo "  reviewed: no"
  fi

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
if [ -z "$first_unreviewed" ]; then
  echo "earlier reviews: all layers"
elif [ "$reviewed_count" -eq 0 ]; then
  echo "earlier reviews: none, so review every layer"
else
  echo "earlier reviews: the $reviewed_count lowest layers; review from $first_unreviewed"
  echo "follow-up range: $last_reviewed...$top"
fi

if [ -n "$record" ]; then
  [ -z "$fixes" ] || fingerprints="$fingerprints$(fingerprint "$top" "$fixes")"$'\n'
  mkdir -p "$(dirname "$reviewed_file")"
  { [ ! -f "$reviewed_file" ] || cat "$reviewed_file"; printf '%s' "$fingerprints"; } |
    { grep -v '^$' || true; } | sort -u >"$reviewed_file.tmp"
  mv "$reviewed_file.tmp" "$reviewed_file"
  echo "recorded: every layer up to $top${fixes:+ and the fix branch $fixes} in $reviewed_file"
fi

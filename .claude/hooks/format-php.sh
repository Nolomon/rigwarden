#!/bin/bash
# PostToolUse hook: format a PHP file with Pint right after Claude edits it,
# so style never reaches review or CI. Silent unless Pint itself fails.
# It keeps unused imports: an import added in one edit is often used only by
# the next edit. `composer lint` and CI still remove or flag them.
set -euo pipefail

file="$(node -e 'let s="";process.stdin.on("data",d=>s+=d).on("end",()=>{try{console.log(JSON.parse(s).tool_input?.file_path??"")}catch{console.log("")}})')"
case "$file" in
  *.php) ;;
  *) exit 0 ;;
esac
[ -f "$file" ] || exit 0

root="$(cd "${CLAUDE_PROJECT_DIR:-$(git rev-parse --show-toplevel)}" && pwd -P)"
# Only this project's files: leave PHP edited anywhere else alone.
case "$(cd "$(dirname "$file")" && pwd -P)/" in
  "$root"/*) ;;
  *) exit 0 ;;
esac

cd "$root"
[ -x vendor/bin/pint ] || exit 0
vendor/bin/pint --quiet --config .claude/hooks/pint-on-edit.json "$file" || {
  echo "Pint could not format $file" >&2
  exit 2
}

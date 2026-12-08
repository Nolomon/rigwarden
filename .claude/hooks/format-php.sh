#!/bin/bash
# PostToolUse hook: format a PHP file with Pint right after Claude edits it,
# so style never reaches review or CI. Silent unless Pint itself fails.
set -euo pipefail

file="$(node -e 'let s="";process.stdin.on("data",d=>s+=d).on("end",()=>{try{console.log(JSON.parse(s).tool_input?.file_path??"")}catch{console.log("")}})')"
case "$file" in
  *.php) ;;
  *) exit 0 ;;
esac
[ -f "$file" ] || exit 0

cd "${CLAUDE_PROJECT_DIR:-$(git rev-parse --show-toplevel)}"
[ -x vendor/bin/pint ] || exit 0
vendor/bin/pint --quiet "$file" || {
  echo "Pint could not format $file" >&2
  exit 2
}

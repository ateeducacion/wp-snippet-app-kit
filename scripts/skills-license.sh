#!/usr/bin/env bash
# Keeps a LICENSE with every skill after update-skills.yml has updated them
# from their origin (R-11.2).
#
# `gh skill update` replaces each skill directory with the upstream tree. If
# upstream ships a LICENSE it lands here, and it is never overwritten: a
# license change upstream must reach the kit. If it does not, the LICENSE the
# kit already redistributed is restored from HEAD, with a warning to review
# whether upstream changed its license. A skill with no LICENSE now and none
# before fails the run: no pull request goes out without a license.
#
# Usage: bash scripts/skills-license.sh   (from the repository root)
#
# Exit codes: 0 every skill has a license, 1 one has none and had none before.

set -euo pipefail

missing=0
for dir in skills/*/; do
	[ -d "$dir" ] || continue
	skill=$(basename "$dir")
	# Upstream brought it: it wins, so a license change is picked up.
	if [ -e "skills/$skill/LICENSE" ]; then
		continue
	fi
	if git cat-file -e "HEAD:skills/$skill/LICENSE" 2>/dev/null; then
		git show "HEAD:skills/$skill/LICENSE" > "skills/$skill/LICENSE"
		echo "::warning file=skills/$skill/LICENSE::$skill no trae LICENSE de su origen; se conserva el que ya tenía el kit. Revise si el origen cambió de licencia."
	else
		echo "::error file=skills/$skill/LICENSE::$skill no tiene LICENSE y no había una antes; no se abre un PR sin licencia."
		missing=1
	fi
done
exit "$missing"

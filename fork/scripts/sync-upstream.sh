#!/usr/bin/env bash
# Merge the latest ITFlow (upstream/master) into the current branch, then run our tests.
# Stops on a merge conflict and names the conflicted files, marking the ones we hook (FORK_CHANGES.md).
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"

if ! git remote get-url upstream >/dev/null 2>&1; then
    git remote add upstream https://github.com/itflow-org/itflow.git
fi
if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    echo "Commit or stash your changes first." >&2
    exit 1
fi

git fetch --quiet upstream master
before=$(git rev-parse HEAD)

if ! git merge --no-ff --no-edit upstream/master; then
    echo
    echo "Merge conflicts in:"
    git diff --name-only --diff-filter=U | while read -r file; do
        if grep -qF "\`$file\`" FORK_CHANGES.md; then
            echo "  $file   <- one of our hooked files: keep upstream's version and put the Fork: hook back"
        else
            echo "  $file"
        fi
    done
    echo "Fix them, then: git add <files> && git commit, and run this script's checks again."
    exit 1
fi

if [ "$(git rev-parse HEAD)" = "$before" ]; then
    exit 0
fi

echo "Checking PHP syntax of the files the merge changed..."
git diff --name-only --diff-filter=AM "$before" HEAD -- '*.php' | grep -v '^libs/' | while read -r file; do
    php -l "$file" >/dev/null || { echo "Syntax error in $file" >&2; exit 1; }
done

echo "Running fork tests..."
(cd fork && { [ -d vendor ] || composer install --quiet; } && vendor/bin/phpunit)

echo "Merged $(git rev-parse --short upstream/master). Apply database updates on dev: docker compose exec -T app php scripts/update_cli.php --update_db"

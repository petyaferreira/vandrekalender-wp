#!/bin/bash
# Removes what agents leave behind on this machine once their work is merged:
# worktrees and their local branches, local branches without a worktree, and
# vk-preview-* containers. The first
# Claude Code session of the day runs it from a SessionStart hook
# (docs/contributing/local-dev.md → Daily cleanup), or run it by hand.
#
#   ./cleanup-merged.sh                 remove what is safe to remove, log the rest
#   ./cleanup-merged.sh --dry-run       only log what it would do
#   ./cleanup-merged.sh --session-start the hook: once a day, in the background, into the log
#   ./cleanup-merged.sh --self-test     check the rules on a throwaway repo (run by validate.sh)
#
# A worktree is removed only when all of these hold:
#   - GitHub has a merged PR from its branch (the PR is the only check: git branch -d
#     compares a pushed branch with its own upstream, not main; found in #195)
#   - its HEAD is in that PR (no commits made after the merge)
#   - git status shows nothing but untracked node_modules/ and vendor/
# The main checkout, detached and locked worktrees are always kept, and so is
# $KEEP_WORKTREE (the hook sets it to the worktree the new session works in).
#
# After the worktrees, a local branch that no worktree has checked out (never main,
# never the branch of the main checkout) is removed with the same two PR checks:
# a merged PR from it, and its tip in that PR. An open PR, a closed one, no PR and
# commits after the PR keep it, and the log says which.
#
# A vk-preview-* container is removed when a folder it mounts is gone, i.e. the
# worktree it served was removed (by this script or by hand).
#
# One line per worktree, branch and container. Exits 1 if anything could not be checked
# or removed, so a failing run shows up in the log instead of passing quietly.
# Safe to run again: a second run finds nothing left to do.

set -uo pipefail

REPO=petyaferreira/vandrekalender-wp
OWNER=${REPO%%/*}

DRY_RUN=0
ERRORS=0
LOG=${CLEANUP_LOG:-$HOME/Library/Logs/vandrekalender-cleanup.log}

log() {
    echo "$(date '+%Y-%m-%d %H:%M') $*"
}

error() {
    log "ERROR: $*"
    ERRORS=1
}

# Untracked node_modules and vendor are the only leftovers a worktree may have
# (docs/contributing/local-dev.md). Prints the other status lines.
unexpected_changes() {
    git -C "$1" status --porcelain --ignored=no | while IFS= read -r line; do
        case "$line" in
            '?? node_modules' | '?? node_modules/' | '?? vendor' | '?? vendor/' | \
                '?? '*/node_modules | '?? '*/node_modules/ | '?? '*/vendor | '?? '*/vendor/) ;;
            *) echo "$line" ;;
        esac
    done
}

# PRs from <branch>, one "<number> <state> <merged yes|no> <head sha>" line each.
prs_for_branch() {
    gh api "repos/$REPO/pulls?state=all&per_page=100&head=$OWNER:$1" |
        jq -r '.[] | "\(.number) \(.state) \(if .merged_at then "yes" else "no" end) \(.head.sha)"'
}

# pr_status <branch> <dir> → sets merged_pr, open_pr and closed_pr (the reason it is
# neither merged nor open, if any) from GitHub's PRs for the branch. <dir> is where the
# branch's tip is read: HEAD must be part of a merged PR, a commit after it is new work.
# Returns 1 when GitHub could not be asked.
pr_status() {
    local branch="$1" dir="$2" prs number state merged sha
    merged_pr="" open_pr="" closed_pr=""

    prs=$(prs_for_branch "$branch") || return 1

    while read -r number state merged sha; do
        [ -z "$number" ] && continue
        if [ "$merged" = yes ]; then
            if git -C "$dir" merge-base --is-ancestor "$branch" "$sha" 2>/dev/null; then
                merged_pr=$number
            elif [ -z "$merged_pr" ]; then
                closed_pr="$number merged, but the branch has commits after it"
            fi
        elif [ "$state" = open ]; then
            open_pr=$number
        elif [ -z "$closed_pr" ]; then
            closed_pr="$number closed without merging"
        fi
    done <<<"$prs"
}

# Prints why a branch stays, from the variables pr_status set. Returns 0 when it stays.
keep_reason() {
    if [ -n "$open_pr" ]; then
        echo "PR #$open_pr open"
    elif [ -n "$merged_pr" ]; then
        return 1
    elif [ -n "$closed_pr" ]; then
        echo "PR #$closed_pr"
    else
        echo "no PR from $1"
    fi
}

# check_worktree <path> <branch> → removes it or logs why it stays
check_worktree() {
    local path="$1" branch="$2" name merged_pr open_pr closed_pr reason changes
    name=$(basename "$path")

    if ! pr_status "$branch" "$path"; then
        error "kept $name ($branch): could not ask GitHub for its PR"
        return
    fi
    if reason=$(keep_reason "$branch"); then
        log "kept $name ($reason)"
        return
    fi

    changes=$(unexpected_changes "$path")
    if [ -n "$changes" ]; then
        log "kept $name (PR #$merged_pr merged, but it has changes; ask Petya):"
        echo "$changes" | sed 's/^/    /'
        return
    fi

    if [ "$DRY_RUN" -eq 1 ]; then
        log "would remove $name and branch $branch (PR #$merged_pr merged)"
        return
    fi
    # --force only because node_modules/vendor count as untracked; checked above.
    if git worktree remove --force "$path" && git branch -D -q "$branch"; then
        log "removed $name and branch $branch (PR #$merged_pr merged)"
    else
        error "could not remove $name ($branch), PR #$merged_pr merged"
    fi
}

check_worktrees() {
    local main="" path="" branch="" locked=0 line

    # Porcelain output: one block per worktree, the main checkout first, blank line after each.
    while IFS= read -r line; do
        case "$line" in
            'worktree '*) path=${line#worktree } ;;
            'branch refs/heads/'*) branch=${line#branch refs/heads/} ;;
            locked*) locked=1 ;;
            '')
                if [ -z "$path" ]; then
                    :
                elif [ -z "$main" ]; then
                    main=$path
                elif [ "$locked" -eq 1 ]; then
                    log "kept $(basename "$path") (locked)"
                elif [ "$path" = "${KEEP_WORKTREE:-}" ]; then
                    log "kept $(basename "$path") (the session that started this run works in it)"
                elif [ -z "$branch" ]; then
                    log "kept $(basename "$path") (detached HEAD, no branch to check)"
                elif [ ! -d "$path" ]; then
                    log "kept $(basename "$path") ($branch): folder is gone, git worktree prune clears it"
                else
                    check_worktree "$path" "$branch"
                fi
                path="" branch="" locked=0
                ;;
        esac
    done < <(git worktree list --porcelain; echo)
}

# check_branch <branch> → removes a local branch no worktree has checked out, or logs why not
check_branch() {
    local branch="$1" merged_pr open_pr closed_pr reason

    if ! pr_status "$branch" .; then
        error "kept branch $branch: could not ask GitHub for its PR"
        return
    fi
    if reason=$(keep_reason "$branch"); then
        log "kept branch $branch ($reason)"
        return
    fi
    if [ "$DRY_RUN" -eq 1 ]; then
        log "would remove branch $branch (PR #$merged_pr merged)"
    elif git branch -D -q "$branch"; then
        log "removed branch $branch (PR #$merged_pr merged)"
    else
        error "could not remove branch $branch, PR #$merged_pr merged"
    fi
}

# Local branches that no worktree has checked out (the main checkout counts as one), never main.
check_branches() {
    local checked_out branch
    checked_out=$(git worktree list --porcelain | sed -n 's|^branch refs/heads/||p')
    while IFS= read -r branch; do
        [ -z "$branch" ] && continue
        [ "$branch" = main ] && continue
        if grep -qxF -- "$branch" <<<"$checked_out"; then
            continue
        fi
        check_branch "$branch"
    done < <(git for-each-ref --format='%(refname:short)' refs/heads)
}

check_previews() {
    local name sources source missing

    if ! command -v docker >/dev/null 2>&1; then
        log "docker not installed, no preview containers to check"
        return
    fi
    if ! docker info >/dev/null 2>&1; then
        log "docker not running, preview containers not checked"
        return
    fi

    for name in $(docker ps -a --filter 'name=^vk-preview-' --format '{{.Names}}'); do
        if ! sources=$(docker inspect --format '{{range .Mounts}}{{if eq .Type "bind"}}{{println .Source}}{{end}}{{end}}' "$name"); then
            error "could not inspect $name"
            continue
        fi
        missing=""
        while IFS= read -r source; do
            [ -n "$source" ] && [ ! -e "$source" ] && missing=$source
        done <<<"$sources"

        if [ -z "$missing" ]; then
            log "kept $name (its folders still exist)"
        elif [ "$DRY_RUN" -eq 1 ]; then
            log "would remove $name ($missing is gone)"
        elif docker rm -f -v "$name" >/dev/null; then
            log "removed $name ($missing is gone)"
        else
            error "could not remove $name"
        fi
    done
}

run() {
    local top
    top=$(git rev-parse --show-toplevel) || exit 1
    cd "$top" || exit 1
    command -v gh >/dev/null 2>&1 || { error "gh not found on PATH"; exit 1; }
    command -v jq >/dev/null 2>&1 || { error "jq not found on PATH"; exit 1; }

    log "cleanup-merged: start in $top$([ "$DRY_RUN" -eq 1 ] && echo ' (dry run)')"
    check_worktrees
    check_branches
    check_previews
    log "cleanup-merged: done"
    exit "$ERRORS"
}

# The SessionStart hook. Only the first session of the day runs the cleanup:
# the day is claimed in a stamp file next to the shared .git, under a mkdir lock,
# so sessions starting together run it once. The run goes to the background with
# all output in $LOG, so the session does not wait and its context gets nothing.
session_start() {
    local common today stamp lock
    # Cloud sessions (daily agent) have no worktrees of this Mac to clean up.
    [ -n "${CLAUDE_CODE_REMOTE:-}" ] && return 0
    common=$(git rev-parse --path-format=absolute --git-common-dir) || return 1
    KEEP_WORKTREE=$(git rev-parse --show-toplevel) || return 1
    export KEEP_WORKTREE
    today=$(date +%F)
    stamp=$common/cleanup-merged-last-run
    lock=$common/cleanup-merged.lock

    # The lock is held for milliseconds. One older than 10 minutes was left by a
    # killed session: without this, no session would ever run the cleanup again.
    if [ -n "$(find "$lock" -maxdepth 0 -mmin +10 2>/dev/null)" ]; then
        mkdir -p "$(dirname "$LOG")"
        log "cleanup-merged: removed a stale lock $lock" >>"$LOG"
        rmdir "$lock"
    fi
    mkdir "$lock" 2>/dev/null || return 0 # another session is claiming the day right now
    if [ "$(cat "$stamp" 2>/dev/null)" = "$today" ]; then
        rmdir "$lock"
        return 0
    fi
    echo "$today" >"$stamp"
    rmdir "$lock"

    mkdir -p "$(dirname "$LOG")"
    if [ -n "${CLEANUP_FOREGROUND:-}" ]; then # self-test: wait for the run
        "$0" >>"$LOG" 2>&1
    else
        nohup "$0" >>"$LOG" 2>&1 </dev/null &
    fi
    return 0
}

# Builds a throwaway repo with worktrees in every state, fakes gh and docker,
# runs the script on it and compares what is left.
self_test() {
    local script tmp fake repo out failed=0 sha_merged sha_after
    # Cloud sessions set CLAUDE_CODE_REMOTE for every command, and --session-start
    # then does nothing. The cases below expect a run; the cloud case sets it again.
    unset CLAUDE_CODE_REMOTE
    script="$(cd "$(dirname "$0")" && pwd -P)/$(basename "$0")"
    tmp=$(mktemp -d) || return 1
    tmp=$(cd "$tmp" && pwd -P)
    trap 'rm -rf "$tmp"' RETURN
    fake=$tmp/fake
    repo=$tmp/repo
    mkdir -p "$fake/bin" "$fake/prs" "$fake/mounts"

    # gh api repos/.../pulls?...&head=owner:<branch> → $fake/prs/<branch, / as _>.json, or []
    cat >"$fake/bin/gh" <<'EOF'
#!/bin/bash
branch=${2##*head=*:}
file="$FAKE/prs/${branch//\//_}.json"
[ "$branch" = gh-fails ] && exit 1
[ -f "$file" ] && cat "$file" || echo '[]'
EOF
    cat >"$fake/bin/docker" <<'EOF'
#!/bin/bash
case "$1" in
    info) exit 0 ;;
    ps) cat "$FAKE/containers" 2>/dev/null ;;
    inspect) cat "$FAKE/mounts/${!#}" ;;
    rm) echo "${!#}" >>"$FAKE/docker-rm.log" ;;
esac
EOF
    chmod +x "$fake/bin/gh" "$fake/bin/docker"

    g() { git -C "$repo" -c user.name=test -c user.email=test@example.com "$@"; }
    git init -q -b main "$repo"
    # Tracked like in the real repo, so git lists a nested node_modules on its own line.
    mkdir -p "$repo/wp-content/x"
    touch "$repo/wp-content/x/plugin.php"
    g add wp-content
    g commit -q -m init

    # pr <branch> <number> <state> <merged_at> <sha>
    pr() {
        printf '[{"number":%s,"state":"%s","merged_at":%s,"head":{"sha":"%s"}}]\n' "$2" "$3" "$4" "$5" \
            >"$fake/prs/${1//\//_}.json"
    }
    wt() { g worktree add -q -b "$1" "$tmp/$2"; }

    wt fix/1-clean wt-clean
    pr fix/1-clean 1 closed '"2026-01-01"' "$(g rev-parse fix/1-clean)"

    wt fix/2-deps wt-deps
    mkdir -p "$tmp/wt-deps/node_modules" "$tmp/wt-deps/vendor" "$tmp/wt-deps/wp-content/x/node_modules"
    touch "$tmp/wt-deps/node_modules/a" "$tmp/wt-deps/vendor/a" "$tmp/wt-deps/wp-content/x/node_modules/a"
    pr fix/2-deps 2 closed '"2026-01-01"' "$(g rev-parse fix/2-deps)"

    wt fix/3-dirty wt-dirty
    touch "$tmp/wt-dirty/notes.md"
    pr fix/3-dirty 3 closed '"2026-01-01"' "$(g rev-parse fix/3-dirty)"

    wt fix/4-open wt-open
    pr fix/4-open 4 open null "$(g rev-parse fix/4-open)"

    wt fix/5-nopr wt-nopr

    wt fix/6-closed wt-closed
    pr fix/6-closed 6 closed null "$(g rev-parse fix/6-closed)"

    wt fix/7-after wt-after
    sha_merged=$(g rev-parse fix/7-after)
    git -C "$tmp/wt-after" -c user.name=test -c user.email=test@example.com commit -q --allow-empty -m "after merge"
    pr fix/7-after 7 closed '"2026-01-01"' "$sha_merged"

    wt gh-fails wt-ghfails

    g worktree add -q --detach "$tmp/wt-detached"

    wt fix/8-locked wt-locked
    g worktree lock "$tmp/wt-locked"
    pr fix/8-locked 8 closed '"2026-01-01"' "$(g rev-parse fix/8-locked)"

    # Behind its own merged PR (the PR got more commits elsewhere): still removable.
    wt fix/9-behind wt-behind
    sha_after=$(git -C "$tmp/wt-behind" -c user.name=test -c user.email=test@example.com commit-tree -p HEAD -m later "$(g rev-parse 'HEAD^{tree}')")
    pr fix/9-behind 9 closed '"2026-01-01"' "$sha_after"

    # Merged and clean, but a session works in it.
    wt fix/10-session wt-session
    pr fix/10-session 10 closed '"2026-01-01"' "$(g rev-parse fix/10-session)"

    # Branches without a worktree.
    g branch b/merged; pr b/merged 20 closed '"2026-01-01"' "$(g rev-parse b/merged)"
    g branch b/later; sha_merged=$(g rev-parse b/later)
    g -c user.name=test -c user.email=test@example.com worktree add -q --detach "$tmp/wt-later" b/later
    git -C "$tmp/wt-later" -c user.name=test -c user.email=test@example.com commit -q --allow-empty -m later
    g update-ref refs/heads/b/later "$(git -C "$tmp/wt-later" rev-parse HEAD)"
    g worktree remove --force "$tmp/wt-later"
    pr b/later 21 closed '"2026-01-01"' "$sha_merged"
    g branch b/closed; pr b/closed 22 closed null "$(g rev-parse b/closed)"
    g branch b/open; pr b/open 23 open null "$(g rev-parse b/open)"
    g branch b/nopr

    printf 'vk-preview-1\nvk-preview-4\n' >"$fake/containers"
    printf '%s\n' "$tmp/wt-clean/wp-content/plugins" >"$fake/mounts/vk-preview-1"
    printf '%s\n' "$tmp/wt-open/wp-content" >"$fake/mounts/vk-preview-4"
    mkdir -p "$tmp/wt-clean/wp-content/plugins" "$tmp/wt-open/wp-content"

    out=$(cd "$repo" && FAKE=$fake KEEP_WORKTREE=$tmp/wt-session PATH="$fake/bin:$PATH" "$script" 2>&1)
    local status=$?

    check() {
        if ! eval "$2"; then
            echo "cleanup-merged: $1"
            failed=1
        fi
    }
    check "exit status should be 1 (gh failed for one branch), got $status" '[ "$status" -eq 1 ]'
    check "merged clean worktree should be removed" '[ ! -d "$tmp/wt-clean" ] && ! g rev-parse -q --verify fix/1-clean >/dev/null'
    check "merged worktree with only node_modules/vendor should be removed" '[ ! -d "$tmp/wt-deps" ]'
    check "merged worktree that is behind its PR should be removed" '[ ! -d "$tmp/wt-behind" ]'
    check "worktree with other untracked files should stay" '[ -f "$tmp/wt-dirty/notes.md" ] && g rev-parse -q --verify fix/3-dirty >/dev/null'
    check "worktree with an open PR should stay" '[ -d "$tmp/wt-open" ]'
    check "worktree without a PR should stay" '[ -d "$tmp/wt-nopr" ]'
    check "worktree whose PR was closed unmerged should stay" '[ -d "$tmp/wt-closed" ]'
    check "worktree with commits after the merge should stay" '[ -d "$tmp/wt-after" ]'
    check "worktree should stay when GitHub cannot be asked" '[ -d "$tmp/wt-ghfails" ]'
    check "detached worktree should stay" '[ -d "$tmp/wt-detached" ]'
    check "locked worktree should stay" '[ -d "$tmp/wt-locked" ]'
    check "the worktree of the session that started the run should stay" '[ -d "$tmp/wt-session" ]'
    check "merged branch without a worktree should be removed" '! g rev-parse -q --verify b/merged >/dev/null'
    check "merged branch with a later commit should stay" 'g rev-parse -q --verify b/later >/dev/null'
    check "branch whose PR was closed unmerged should stay" 'g rev-parse -q --verify b/closed >/dev/null'
    check "branch with an open PR should stay" 'g rev-parse -q --verify b/open >/dev/null'
    check "branch without a PR should stay" 'g rev-parse -q --verify b/nopr >/dev/null'
    check "the log should say why a branch stayed" 'grep -q "kept branch b/later (PR #21 merged, but the branch has commits after it)" <<<"$out"'
    check "main checkout should stay" '[ -d "$repo/.git" ] && g rev-parse -q --verify main >/dev/null'
    check "preview of a removed worktree should be removed, the other kept" \
        '[ "$(cat "$fake/docker-rm.log" 2>/dev/null)" = vk-preview-1 ]'
    check "the log should say why the dirty worktree stayed" 'grep -q "kept wt-dirty (PR #3 merged, but it has changes" <<<"$out"'

    # Second run: nothing left to remove, and the dry run changes nothing.
    rm -f "$fake/docker-rm.log"
    echo vk-preview-4 >"$fake/containers"
    out=$(cd "$repo" && FAKE=$fake KEEP_WORKTREE=$tmp/wt-session PATH="$fake/bin:$PATH" "$script" --dry-run 2>&1)
    check "dry run should remove nothing" '! grep -q "would remove" <<<"$out" && [ ! -f "$fake/docker-rm.log" ]'

    # --session-start: runs once a day, into the log, and prints nothing.
    local log=$tmp/logs/cleanup.log hook_out
    hook_out=$(cd "$tmp/wt-session" && FAKE=$fake PATH="$fake/bin:$PATH" CLEANUP_LOG=$log CLEANUP_FOREGROUND=1 \
        "$script" --session-start 2>&1 && cd "$tmp/wt-open" && FAKE=$fake PATH="$fake/bin:$PATH" \
        CLEANUP_LOG=$log CLEANUP_FOREGROUND=1 "$script" --session-start 2>&1)
    check "--session-start should print nothing (it would go into the session)" '[ -z "$hook_out" ]'
    check "--session-start should run once a day, got $(grep -c 'cleanup-merged: start' "$log" 2>/dev/null) runs" \
        '[ "$(grep -c "cleanup-merged: start" "$log")" -eq 1 ]'
    check "--session-start should keep the worktree the session starts in" '[ -d "$tmp/wt-session" ]'
    check "--session-start should stamp today" '[ "$(cat "$repo/.git/cleanup-merged-last-run")" = "$(date +%F)" ]'
    rm -f "$repo/.git/cleanup-merged-last-run" "$log"
    mkdir "$repo/.git/cleanup-merged.lock" && touch -t 202601010000 "$repo/.git/cleanup-merged.lock"
    (cd "$repo" && FAKE=$fake PATH="$fake/bin:$PATH" CLEANUP_LOG=$log CLEANUP_FOREGROUND=1 "$script" --session-start)
    check "--session-start should clear a stale lock and run" \
        'grep -q "stale lock" "$log" && grep -q "cleanup-merged: start" "$log" && [ ! -d "$repo/.git/cleanup-merged.lock" ]'
    rm -f "$repo/.git/cleanup-merged-last-run" "$log"
    (cd "$repo" && CLAUDE_CODE_REMOTE=true CLEANUP_LOG=$log CLEANUP_FOREGROUND=1 "$script" --session-start)
    check "--session-start should do nothing in a cloud session" '[ ! -e "$log" ]'

    if [ "$failed" -ne 0 ]; then
        echo "--- output of the run:"
        echo "$out"
        return 1
    fi
    echo "cleanup-merged: all rules match"
}

case "${1:-}" in
    --self-test)
        self_test
        exit $?
        ;;
    --dry-run) DRY_RUN=1 run ;;
    --session-start)
        session_start
        exit $?
        ;;
    '') run ;;
    *)
        echo "usage: ./cleanup-merged.sh [--dry-run | --session-start | --self-test]" >&2
        exit 2
        ;;
esac

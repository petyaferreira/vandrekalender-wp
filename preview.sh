#!/bin/bash
# Starts, stops and lists the preview containers that show a worktree's branch in
# the browser (docs/contributing/local-dev.md → Clean up what you start).
#
#   ./preview.sh <worktree> <issue>   start vk-preview-<issue> on port 9000+<issue>
#   ./preview.sh stop <issue>         remove it, with its volume
#   ./preview.sh --list               show every vk-preview-* container (leftovers too)
#   ./preview.sh --self-test          check the commands it builds, with a fake docker (run by validate.sh)
#
# The container is the main stack's WordPress image with the same WORDPRESS_* settings,
# on the main stack's network, with the worktree's theme and plugin over the main
# checkout's, and preview/mu-plugin.php so Polylang's cached links use the preview's port.
# It uses the MAIN DATABASE: whatever it writes changes the main site too.
# Run it from the main checkout (it reads .env and finds the running main stack).

set -uo pipefail

PREFIX=vk-preview-
BASE_PORT=9000

die() {
    echo "❌ $*" >&2
    exit 1
}

usage() {
    sed -n '2,9p' "$0" | sed 's/^# \{0,1\}//' >&2
    exit 2
}

is_issue() {
    [[ "$1" =~ ^[0-9]+$ ]] && [ "$1" -ge 1 ] && [ "$1" -le 50000 ]
}

need_docker() {
    command -v docker >/dev/null 2>&1 || die "docker not installed"
    docker info >/dev/null 2>&1 || die "docker is not running"
}

start() {
    local worktree=$1 issue=$2 name port project main_id main_dir image network var envfile has_db=0
    local -a args=()
    is_issue "$issue" || die "issue must be a number, got '$issue'"
    [ -d "$worktree/wp-content/themes/vandrekalender-theme" ] || die "$worktree is not a worktree of this repo"
    [ -d "$worktree/wp-content/plugins/vandrekalender-events" ] || die "$worktree is not a worktree of this repo"
    worktree=$(cd "$worktree" && pwd -P)
    name=$PREFIX$issue
    port=$((BASE_PORT + issue))

    need_docker
    command -v jq >/dev/null 2>&1 || die "jq not found on PATH"
    [ -f .env ] || die "run this from the main checkout (no .env here)"
    project=$(grep '^PROJECT_NAME=' .env | cut -d '=' -f2)
    [ -n "$project" ] || die "PROJECT_NAME not found in .env"
    main_id=$(docker compose --env-file .env -p "$project" ps -q wordpress) || die "could not look up the main stack"
    [ -n "$main_id" ] || die "the main WordPress container is not running. Start it with ./start.sh"
    if docker inspect "$name" >/dev/null 2>&1; then
        die "$name already exists. Remove it first: ./preview.sh stop $issue"
    fi

    image=$(docker inspect --format '{{.Config.Image}}' "$main_id") || die "could not inspect the main container"
    main_dir=$(docker inspect --format '{{index .Config.Labels "com.docker.compose.project.working_dir"}}' "$main_id") || die "could not inspect the main container"
    network=$(docker inspect --format '{{range $k, $v := .NetworkSettings.Networks}}{{println $k}}{{end}}' "$main_id" | head -n 1)
    [ -n "$main_dir" ] && [ -n "$network" ] || die "could not read the main container's folder or network"
    [ -f "$main_dir/preview/mu-plugin.php" ] || die "$main_dir/preview/mu-plugin.php is missing: update the main checkout"

    # The main container's WORDPRESS_* settings, so the preview is configured the same way each time.
    # WORDPRESS_CONFIG_EXTRA has newlines, so the list is NUL-separated. The URL constants make
    # WordPress stay on the preview's port instead of redirecting to the main site.
    envfile=$(mktemp) || die "could not create a temp file"
    # Expanded now: the trap runs after start() returns, when the local envfile is gone.
    # shellcheck disable=SC2064
    trap "rm -f '$envfile'" EXIT
    docker inspect "$main_id" | jq -j '.[0].Config.Env[] | select(startswith("WORDPRESS_")) | . + "\u0000"' >"$envfile" ||
        die "could not read the main container's WORDPRESS_* settings"
    while IFS= read -r -d '' var; do
        if [[ "$var" == WORDPRESS_CONFIG_EXTRA=* ]]; then
            var="$var
define( 'WP_HOME', 'http://localhost:$port' );
define( 'WP_SITEURL', 'http://localhost:$port' );"
        fi
        [[ "$var" == WORDPRESS_DB_HOST=* ]] && has_db=1
        args+=(-e "$var")
    done <"$envfile"
    # Without the database settings the container would start and then fail on every page.
    # Checked per entry: the list is NUL-separated, so a line-anchored grep would only see the first one.
    [ "$has_db" -eq 1 ] || die "the main container has no WORDPRESS_DB_HOST setting"

    docker run -d --name "$name" --network "$network" -p "$port:80" "${args[@]}" \
        -v "$main_dir/wp-content/themes:/var/www/html/wp-content/themes" \
        -v "$main_dir/wp-content/plugins:/var/www/html/wp-content/plugins" \
        -v "$worktree/wp-content/themes/vandrekalender-theme:/var/www/html/wp-content/themes/vandrekalender-theme" \
        -v "$worktree/wp-content/plugins/vandrekalender-events:/var/www/html/wp-content/plugins/vandrekalender-events" \
        -v "$main_dir/wp-content/uploads:/var/www/html/wp-content/uploads" \
        -v "$main_dir/wp-content/uploads-webpc:/var/www/html/wp-content/uploads-webpc" \
        -v "$main_dir/custom.ini:/usr/local/etc/php/conf.d/custom.ini" \
        -v "$main_dir/preview/mu-plugin.php:/var/www/html/wp-content/mu-plugins/vk-preview.php:ro" \
        "$image" >/dev/null || die "docker run failed"

    echo "✅ $name serves $worktree on http://localhost:$port"
    echo "⚠️  It uses the MAIN database: anything it writes changes the main site too."
    echo "   Remove it as soon as the check is done: ./preview.sh stop $issue"
}

stop() {
    local issue=$1 name
    is_issue "$issue" || die "issue must be a number, got '$issue'"
    name=$PREFIX$issue
    need_docker
    docker inspect "$name" >/dev/null 2>&1 || die "no container $name (see ./preview.sh --list)"
    docker rm -f -v "$name" >/dev/null || die "could not remove $name"
    echo "✅ removed $name"
}

list() {
    need_docker
    local out
    out=$(docker ps -a --filter "name=^$PREFIX" --format '{{.Names}}\t{{.Status}}\t{{.Ports}}') || die "docker ps failed"
    if [ -z "$out" ]; then
        echo "No preview containers."
    else
        printf '%b\n' "$out"
    fi
}

# Runs the commands above against a fake docker and compares what it was asked to do.
self_test() {
    local script tmp failed=0 out
    script="$(cd "$(dirname "$0")" && pwd -P)/$(basename "$0")"
    tmp=$(mktemp -d) || return 1
    tmp=$(cd "$tmp" && pwd -P)
    trap 'rm -rf "$tmp"' RETURN
    mkdir -p "$tmp/bin" "$tmp/main/preview" "$tmp/wt/wp-content/themes/vandrekalender-theme" "$tmp/wt/wp-content/plugins/vandrekalender-events"
    echo PROJECT_NAME=demo >"$tmp/main/.env"
    touch "$tmp/main/preview/mu-plugin.php"

    # A fake docker: logs every call, knows one main container and, once run, the preview.
    cat >"$tmp/bin/docker" <<'FAKE_DOCKER'
#!/bin/bash
echo "$*" >>"$FAKE/calls"
case "$1" in
info) exit 0 ;;
compose) echo main123 ;;
inspect)
    case "$*" in
    *"{{.Config.Image}}"*) echo demo-wordpress ;;
    *working_dir*) echo "$FAKE/main" ;;
    *Networks*) echo demo_default ;;
    *main123*) [ -f "$FAKE/noenv" ] && { echo '[{"Config":{"Env":["PATH=/x"]}}]'; exit 0; }; printf '%s\n' '[{"Config":{"Env":["PATH=/x","WORDPRESS_DB_USER=wp","WORDPRESS_CONFIG_EXTRA=define( '"'"'A'"'"', 1 );\ndefine( '"'"'B'"'"', 2 );","WORDPRESS_DB_HOST=db"]}}]' ;;
    *) [ -f "$FAKE/running" ] ;;
    esac ;;
run) touch "$FAKE/running" ;;
rm) rm -f "$FAKE/running" ;;
ps) if [ -f "$FAKE/running" ]; then printf 'vk-preview-7\tUp\t0.0.0.0:9007->80/tcp\n'; fi ;;
esac
FAKE_DOCKER
    chmod +x "$tmp/bin/docker"
    export FAKE=$tmp

    check() {
        if ! eval "$2"; then
            echo "FAIL: $1" >&2
            failed=1
        fi
    }

    out=$(cd "$tmp/main" && PATH="$tmp/bin:$PATH" "$script" "$tmp/wt" 7 2>&1)
    check "start should succeed and warn about the main database" '[[ "$out" == *"MAIN database"* && "$out" == *"localhost:9007"* ]]'
    check "start should print no shell errors" '[[ "$out" != *"unbound variable"* && "$out" != *"command not found"* ]]'
    check "start should name the container vk-preview-7 on port 9007" 'grep -q -- "run -d --name vk-preview-7 --network demo_default -p 9007:80" "$tmp/calls"'
    check "start should mount the worktree theme and plugin" 'grep -q -- "-v $tmp/wt/wp-content/themes/vandrekalender-theme:" "$tmp/calls" && grep -q -- "-v $tmp/wt/wp-content/plugins/vandrekalender-events:" "$tmp/calls"'
    check "start should copy WORDPRESS_* settings only, and keep CONFIG_EXTRA's second line" 'grep -q -- "-e WORDPRESS_DB_HOST=db" "$tmp/calls" && ! grep -q -- "PATH=/x" "$tmp/calls" && grep -q "^define( .B., 2 );" "$tmp/calls"'
    check "start should mount the preview mu-plugin read-only" 'grep -q -- "-v $tmp/main/preview/mu-plugin.php:/var/www/html/wp-content/mu-plugins/vk-preview.php:ro" "$tmp/calls"'
    check "start should set WP_HOME to the preview port" 'grep -q "WP_HOME.*localhost:9007" "$tmp/calls"'

    out=$(cd "$tmp/main" && PATH="$tmp/bin:$PATH" "$script" "$tmp/wt" 7 2>&1)
    check "a second start of the same issue should refuse" '[[ "$out" == *"already exists"* ]]'
    out=$(PATH="$tmp/bin:$PATH" "$script" --list 2>&1)
    check "--list should show the container" '[[ "$out" == *vk-preview-7* ]]'
    out=$(PATH="$tmp/bin:$PATH" "$script" stop 7 2>&1)
    check "stop should remove the container with its volume" 'grep -q -- "rm -f -v vk-preview-7" "$tmp/calls"'
    out=$(PATH="$tmp/bin:$PATH" "$script" --list 2>&1)
    check "--list should show nothing after stop" '[[ "$out" == "No preview containers." ]]'
    touch "$tmp/noenv"
    : >"$tmp/calls"
    out=$(cd "$tmp/main" && PATH="$tmp/bin:$PATH" "$script" "$tmp/wt" 8 2>&1)
    check "a main container without WORDPRESS_* settings should fail before docker run" '[[ "$out" == *"no WORDPRESS_DB_HOST"* ]] && ! grep -q "^run " "$tmp/calls"'
    rm "$tmp/noenv"
    out=$(PATH="$tmp/bin:$PATH" "$script" stop abc 2>&1)
    check "a non-numeric issue should be refused" '[[ "$out" == *"must be a number"* ]]'
    out=$(cd "$tmp/main" && PATH="$tmp/bin:$PATH" "$script" "$tmp/main" 7 2>&1)
    check "a folder that is no worktree should be refused" '[[ "$out" == *"not a worktree"* ]]'

    [ "$failed" -eq 0 ] && echo "preview.sh self-test passed"
    return "$failed"
}

case "${1:-}" in
--self-test) self_test ;;
--list) list ;;
stop) [ $# -eq 2 ] || usage; stop "$2" ;;
"" | -h | --help) usage ;;
*) [ $# -eq 2 ] || usage; start "$1" "$2" ;;
esac

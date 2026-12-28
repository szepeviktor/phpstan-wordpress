#!/usr/bin/env bash
set -euo pipefail

cd "$GITHUB_WORKSPACE"

config="$PHPSTAN_WP_TOOLS/action.neon"
extension="$PHPSTAN_WP_TOOLS/vendor/szepeviktor/phpstan-wordpress/extension.neon"
if [[ ! -f "$extension" ]]; then
    echo 'WordPress extension was not installed.' >&2
    exit 1
fi

{
    echo 'includes:'
    printf '    - %s\n' "$(php -r 'echo json_encode($argv[1], JSON_UNESCAPED_SLASHES);' "$extension")"
    if [[ -n "$ACTION_CONFIGURATION" ]]; then
        if [[ ! -f "$ACTION_CONFIGURATION" ]]; then
            echo "Configuration file not found: $ACTION_CONFIGURATION" >&2
            exit 1
        fi
        project_config="$(realpath "$ACTION_CONFIGURATION")"
        printf '    - %s\n' "$(php -r 'echo json_encode($argv[1], JSON_UNESCAPED_SLASHES);' "$project_config")"
    fi
} > "$config"

command=(php "$PHPSTAN_WP_TOOLS/vendor/bin/phpstan" analyse --no-progress --configuration="$config" --level="$ACTION_LEVEL")

if [[ -n "$ACTION_AUTOLOAD_FILE" ]]; then
    if [[ ! -f "$ACTION_AUTOLOAD_FILE" ]]; then
        echo "Autoload file not found: $ACTION_AUTOLOAD_FILE" >&2
        exit 1
    fi
    command+=(--autoload-file="$(realpath "$ACTION_AUTOLOAD_FILE")")
fi

paths=()
while IFS= read -r path || [[ -n "$path" ]]; do
    [[ -z "$path" ]] || paths+=("$path")
done <<< "$ACTION_PATHS"

if (( ${#paths[@]} == 0 )) && [[ -z "$ACTION_CONFIGURATION" ]]; then
    paths=(.)
fi

command+=("${paths[@]}")
"${command[@]}"

#!/usr/bin/env bash
# Formats staged PHP files with the fixer installed in packages/php/vendor.
# Skips with a notice when packages/php/vendor has not been installed yet.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
php_dir="$root/packages/php"

if [ "$#" -eq 0 ]; then
    exit 0
fi

if [ -f "$php_dir/vendor/bin/php-cs-fixer" ]; then
    config_args=()
    for candidate in .php-cs-fixer.php .php-cs-fixer.dist.php; do
        if [ -f "$php_dir/$candidate" ]; then
            config_args=("--config=$php_dir/$candidate")
            break
        fi
    done
    exec php "$php_dir/vendor/bin/php-cs-fixer" fix ${config_args[@]+"${config_args[@]}"} --path-mode=intersection -- "$@"
fi

if [ -f "$php_dir/vendor/bin/phpcbf" ]; then
    standard_args=()
    for candidate in phpcs.xml phpcs.xml.dist .phpcs.xml .phpcs.xml.dist; do
        if [ -f "$php_dir/$candidate" ]; then
            standard_args=("--standard=$php_dir/$candidate")
            break
        fi
    done
    # phpcbf exits 1 when it fixed every problem and 2 when problems remain that it cannot fix.
    status=0
    php "$php_dir/vendor/bin/phpcbf" ${standard_args[@]+"${standard_args[@]}"} -- "$@" || status=$?
    if [ "$status" -le 1 ]; then
        exit 0
    fi
    exit "$status"
fi

echo "lint-staged: packages/php/vendor has no php-cs-fixer or phpcbf; run 'composer install' in packages/php/ to format PHP files." >&2
exit 0

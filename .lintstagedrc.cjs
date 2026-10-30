/**
 * Staged-file formatting.
 *
 * Prettier formats root and packages/node/ files; packages/php/ and packages/python/ are excluded through
 * .prettierignore. PHP files are formatted by the PHP package's own fixer, which runs only after
 * `composer install` in packages/php/ has installed it. Python files are formatted by ruff from the Python
 * package's virtual environment (packages/python/.venv), which exists only after its development install.
 * Generated code is excluded from every formatter by its ignore/exclude configuration.
 */
module.exports = {
    '*': 'prettier --write --ignore-unknown',
    'packages/php/**/*.php': 'scripts/lint-staged-php.sh',
    'packages/python/**/*.py': 'scripts/lint-staged-python.sh',
};

/**
 * Conventional Commits for the SDK monorepo.
 *
 * The scope names the part of the repository the commit changes:
 * - php:    the Composer package in packages/php/
 * - node:   the npm package in packages/node/
 * - python: the PyPI package in packages/python/
 * - spec:   the pinned OpenAPI document in spec/
 * - ci:     GitHub Actions workflows
 * - repo:   root tooling, documentation and shared rules
 */
module.exports = {
    extends: ['@commitlint/config-conventional'],
    rules: {
        'scope-enum': [
            2,
            'always',
            ['php', 'node', 'python', 'spec', 'ci', 'repo'],
        ],
    },
};

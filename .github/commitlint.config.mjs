// Commit format: type(scope): Subject (JOOWP-123). Mirrors commitMessage.regex in .ai/project.json.
/** @type {import('@commitlint/types').UserConfig} */
export default {
    defaultIgnores: true,
    plugins: [
        {
            rules: {
                'subject-jira-key': ({ subject }) => [
                    /^.*[^.] \(JOOWP-[0-9]+\)$/u.test(subject ?? ''),
                    'the subject must end with the Jira key in brackets, for example (JOOWP-123)',
                ],
            },
        },
    ],
    rules: {
        'header-max-length': [2, 'always', 120],
        'header-min-length': [2, 'always', 10],
        'header-full-stop': [2, 'never', '.'],
        'type-enum': [2, 'always', ['feat', 'fix', 'docs', 'style', 'refactor', 'perf', 'test', 'build', 'ci', 'chore', 'revert']],
        'type-empty': [2, 'never'],
        'type-case': [2, 'always', 'lower-case'],
        'scope-empty': [2, 'never'],
        'subject-empty': [2, 'never'],
        'subject-case': [2, 'always', ['sentence-case']],
        'subject-jira-key': [2, 'always'],
    },
};

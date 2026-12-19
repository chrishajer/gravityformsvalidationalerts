@AGENTS.md

## Workflow

- Branch from an up-to-date `master`: `fix/<N>-short-name` or `feature/<N>-short-name`. `master` takes changes only through a pull request, and every commit must be signed.
- The maintainer files issues and merges pull requests. Draft issue text locally; never merge.
- Before pushing, run the Verification commands in AGENTS.md. CI runs only `php -l` (PHP 7.4 and 8.5), because PHPUnit needs private Composer sources.
- A security fix gets a generic branch name, commit messages, and PR title, and no public issue.

## Changelog (`change_log.txt`)

- Line order in each entry: Security, Added, Updated, Fixed, Removed.
- A security fix is only ever `* Added security enhancements.`, with no details.
- One short past-tense line per change, with no examples or explanations.
- Use the Oxford comma in lists of three or more, here and in UI strings and the README.
- Bug issue drafts use the Gravity Forms Bug Report headings without QA: Describe the bug, Steps to reproduce, Expected behavior, Proposed solution, Screenshots, Environment, Additional context.

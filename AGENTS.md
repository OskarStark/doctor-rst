# AGENTS.md

## New rules

Every new rule, and every change to the behaviour of an existing rule, must be
run against the [symfony/symfony-docs](https://github.com/symfony/symfony-docs)
repository before the pull request is opened:

1. Look up the maintained Symfony versions (`maintained_versions` in
   https://symfony.com/releases.json) and start with the **lowest maintained
   branch**, then run it against every newer maintained branch up to the
   development branch. Only these branches count: older branches like `6.4`
   still exist in symfony-docs but are not maintained anymore, so don't test
   against them and don't open pull requests for them.
2. Run only the new rule, with a `.doctor-rst.yaml` that enables just this rule
   (and its options):

   ```bash
   bin/doctor-rst analyze /path/to/symfony-docs --short --no-cache
   ```

3. Go through every violation and decide whether it is correct or a false
   positive:
   - **False positive:** fix the rule, add the case as a valid example to the
     test, and run it again.
   - **Correct violation:** keep it, and add a comparable case as an invalid
     example to the test if it isn't covered yet.
   - **Correct but intended** (e.g. a file outside the rendered docs): document
     the `exclude_rule_for_file` entry symfony-docs needs.
4. Write the result into the pull request description: the branches checked,
   the number of violations per branch and the verdict for each of them.

No violations at all is a result too: mention it, and double-check with a
sample that the rule triggers at all.

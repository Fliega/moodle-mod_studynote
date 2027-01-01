# Contributing

Bug reports, proposals and pull requests are welcome. Everyone taking part follows the
[code of conduct](CODE_OF_CONDUCT.md).

## Reporting problems and proposing changes

Use the [issue forms](https://github.com/Fliega/moodle-mod_studynote/issues/new/choose). For larger changes, open an issue before writing code, so the approach can be
agreed first. Security problems are reported privately, see [SECURITY.md](SECURITY.md).

## Pull requests

1. Fork the repository and create a branch from `main`, named `fix/<topic>` or `feature/<topic>`.
2. Limit the change to one topic.
3. Follow the [Moodle coding style](https://moodledev.io/general/development/policies/codingstyle). Add language strings to
   `lang/en/studynote.php`, in alphabetical order.
4. Add or update PHPUnit or Behat tests for the changed behaviour.
5. Update `CHANGELOG.md`, and `UPGRADING.md` for changes to an API or the database.
6. Open a pull request against `main`. Describe what it changes and how it was tested.

Continuous integration runs [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) on every pull request. All
required checks have to pass before a change is merged. The maintainer merges pull requests as squash commits.

## Running the tests

From the Moodle root, after setting up
[PHPUnit](https://moodledev.io/general/development/tools/phpunit) and [Behat](https://moodledev.io/general/development/tools/behat):

```bash
vendor/bin/phpunit --testsuite mod_studynote_testsuite
php admin/tool/behat/cli/run.php --tags=@mod_studynote
```

The JavaScript tests need neither Moodle nor a browser, only Node 22.15 or newer. Run them in the folder of the plugin:

```bash
node --test 'tests/js/*.test.mjs'
```

The [test plan](docs/TEST_PLAN.md) has the cases to try by hand, the test data and the trial with 300 learners. Add a case for
each new feature and each fixed bug.

JavaScript is built with the Grunt of Moodle (`npx grunt amd` in the folder of the plugin). Commit `amd/build` together with
`amd/src`.

## License

Contributions are accepted under the GNU General Public License v3 or later, the license of this project.

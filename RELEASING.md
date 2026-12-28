# Releasing GiveWP

This document outlines the process for releasing new versions of GiveWP.

## Who does what

* **A person or an agent** can prepare the release, build the release candidate, open the pull requests, draft the GitHub release and check the runs. An agent can also start a failed deploy again when a person asks for it.
* **Only a person** approves pull requests, merges into `master` or `develop`, publishes the GitHub release, starts the release dashboard's deploy and approves the deploy. An agent stops at each of these steps and asks. The release dashboard's deploy merges and publishes by itself, so starting and approving it covers those steps too.

## Which workflow to run

| To do this | Run |
|---|---|
| Prepare the release branch | [`release-prep.yml`](.github/workflows/release-prep.yml) |
| Build a release candidate | [`zip.yml`](.github/workflows/zip.yml), not `generate-zip.yml` |
| Deploy to WordPress.org | [`release.yml`](.github/workflows/release.yml), which starts when the GitHub release is published |
| Update only the readme and images on WordPress.org | [`release-assets.yml`](.github/workflows/release-assets.yml), started on `master` by a person. It waits for a release manager's approval |

## During development

Releases are prepared continuously as features and fixes are merged:

* **Changelog entries** — every PR that changes production code adds an entry with `composer run changelog:add`, which drops a YAML file into `./changelog`. These are compiled into `readme.txt` and `changelog.txt` at release time.  WordPress [recommends](https://developer.wordpress.org/plugins/wordpress-org/how-your-readme-txt-works/#file-size) keeping the latest version's changelog in `readme.txt` and the full history in `changelog.txt`. For Give, this means we reset the `readme.txt` changelog during major version releases.
* **Docblocks** — new or changed code uses `@since TBD`, which is replaced with the real version number at release time.

## Preparing a release

Normal releases follow a [gitflow](https://nvie.com/posts/a-successful-git-branching-model/) pattern: features and fixes land in `develop`, and releases are cut from there.

1. Make sure everything intended for the release is merged into `develop` and CI is green.
2. Create a release branch off `develop` and push it (`release/M26.jigglypuff`: the name carries no version, the files do). Release names are chosen internally each year, so ask a maintainer for the next one instead of making one up.
3. Prepare the branch with the [Release Prep](.github/workflows/release-prep.yml) GitHub Action, which commits the result to it (see [Preparing a release with the Release Prep workflow](#preparing-a-release-with-the-release-prep-workflow)):

   ```bash
   gh workflow run release-prep.yml -f branch=release/M26.jigglypuff -f version=4.16.0
   ```

   To do it on your machine instead, run `composer run release:prep 4.16.0`, then commit and push the result. Both run the full version-bump pipeline:
   1. Updates all version strings — `GIVE_VERSION` and the `Version:` plugin header in `give.php`, and `Stable tag:` in `readme.txt`
   2. Replaces all `@since TBD` / `@deprecated TBD` placeholders with the new version
   3. Compiles the pending entries in `./changelog` into the `readme.txt` and `changelog.txt` changelog

   The local command's options go after `--`, as in `composer run release:prep -- 4.16.0 --dry-run`. `--date YYYY-MM-DD` sets the changelog date (defaults to today). `--dry-run` previews the replaced TBD tags and the changelog without writing, and skips the version strings.

4. Check the plugin requirements — `release:prep` does **not** update these:
   * `Requires at least:` and `Requires PHP:` in the `give.php` plugin header
   * `Requires at least:`, `Tested up to:`, and `Requires PHP:` in `readme.txt` (especially `Tested up to:` when a new WordPress version has shipped)
   * The `= Minimum Requirements =` section in `readme.txt`
5. Pull the branch and review the diff carefully — version strings, replaced TBD tags, and the new changelog entry. Run `composer -- pup check:tbd`, which lists any `TBD` that is left.
6. Validate `readme.txt` with the [WordPress readme validator](https://wordpress.org/plugins/developers/readme-validator/) and preview it on [WPReadme.com](https://wpreadme.com/).
7. Run the test suite (`composer test`) and let CI pass on the release branch. The Release Prep commit doesn't start CI by itself: the next push does, or opening the pull request in step 9.
8. Build a release candidate ZIP for QA by running the [Generate Zip](.github/workflows/zip.yml) GitHub Action against the release branch, with `prerelease` set to `rc` (see [Building a zip with the Generate Zip workflow](#building-a-zip-with-the-generate-zip-workflow)). Attach the ZIP to the release ticket and wait for QA approval. If QA finds a problem, merge the fix into the release branch, repeat step 3 with the same version (if you prep on your machine, commit and push the result), and build a new release candidate.
9. Open a PR for the release branch against `master` and get it approved. A new push removes the approval, and someone other than the last person to push has to approve again.

## Preparing a release with the Release Prep workflow

Step 3 above runs through the [Release Prep](.github/workflows/release-prep.yml) GitHub Action. It runs the same three steps as `composer run release:prep`, with the same `.puprc`, changelog entries and changelogger configuration, through the shared [release-prep action](https://github.com/stellarwp/plugin-toolbox/tree/main/.github/actions/release-prep) in stellarwp/plugin-toolbox. It then commits the result to the release branch as one commit, `Prepare release/M26.jigglypuff (4.16.0)`. Nothing needs to be installed locally.

The NX1 release dashboard uses this workflow for a release's prepare step. To run it by hand once the release branch exists:

```bash
gh workflow run release-prep.yml -f branch=release/M26.jigglypuff -f version=4.16.0
```

* `-f date=YYYY-MM-DD` sets the changelog date; it defaults to today, in UTC.
* The version must be three or four numbers (`4.16.0`, `4.16.0.1`). A pre-release such as `4.16.0-beta.1` is refused before anything changes.
* Running it again for the same version picks up only what the branch gained since: new changelog entries and `TBD` tags. If there is nothing new, it commits nothing.
* The preparation commit does not trigger CI on its own: GitHub does not run workflows for commits made with a workflow's `GITHUB_TOKEN`. Opening the pull request, or any push after it, runs every check on the whole branch, so the missing run only matters when the preparation is the last commit on the branch: the pull request then keeps the checks of the commit before it. A push after it, even an empty commit, runs them.
* `branch` is the release branch to prepare, `release/*` or `hotfix/*`. It has to exist already (step 2 above). Its version has to be lower than or equal to the one you pass: preparing `4.16.0` on a branch already at `4.17.0` is refused.

After it runs, continue from step 4 above. It works the same for a `hotfix/x.y.z` branch.

## Building a zip with the Generate Zip workflow

Step 8 above runs through the [Generate Zip](.github/workflows/zip.yml) GitHub Action, which builds the plugin with pup and names the zip after the version the checkout holds, through the shared [zip-name](https://github.com/stellarwp/plugin-toolbox/tree/main/.github/actions/zip-name) and [release-zip](https://github.com/stellarwp/plugin-toolbox/tree/main/.github/actions/release-zip) actions in stellarwp/plugin-toolbox. The build steps are the ones `.puprc` lists under `build`, the same ones `release.yml` runs, and the POT file is generated after the build, so `languages/give.pot` ends up in the zip. The zip is uploaded to the S3 bucket, announced on Slack when the packaging bot asked for it, and attached to the run as an artifact.

The packaging bot (`bot package <branch> for givewp`) and the NX1 release dashboard dispatch this workflow with `ref` and `production`. To run it by hand:

```bash
gh workflow run zip.yml -f ref=release/M26.jigglypuff -f prerelease=rc
```

| `production` | `prerelease` | `sequence` | Zip |
|---|---|---|---|
| `no` | `dev` (the default) | | `give.4.16.0-dev-<timestamp>-<hash>.zip`, the name a dev build had before, skipped when the bucket already has it |
| `no` | `rc` (or `alpha`, `beta`) | | `give.4.16.0-rc-<timestamp>-<hash>.zip`, always built |
| `no` | `rc` | `2` | `give.4.16.0-rc-2.zip` |
| `yes` | ignored | ignored | `give.4.16.0.zip`, the version files untouched |

* The version inside the zipped files is the same string as the zip name; the branch keeps the clean version.
* `-f expected_version=4.16.0` refuses a build whose files hold another version, before anything is built.
* A production build runs `pup check` strict, so a `TBD` left behind fails it; a QA build only warns.

## Publishing

1. Merge the release branch's pull request into `master` with a merge commit, not a squash or a rebase. From here until the release is published, merge nothing else into `master`: the tag is created from its latest commit, so anything merged in between ships too.
2. Draft a new GitHub release using the version as the tag and title, with the target branch set to `master`. Generate release notes and double-check everything. Don't mark it as a pre-release: a pre-release isn't deployed. From the command line:

   ```bash
   gh release create 4.16.0 --draft --target master --title 4.16.0 --generate-notes
   ```

3. Publish the release.
4. Monitor the [Deploy to WordPress.org](.github/workflows/release.yml) GitHub Action and the Slack notifications. Publishing the release starts a short run, "Start the deploy of 4.16.0", which starts the deploy itself on `master`, "Deploy 4.16.0 to WordPress.org". The deploy waits for a release manager's approval before it uploads anything: open the run, click **Review deployments** and approve it. Whoever starts a deploy by hand can't approve it, so another release manager has to.
5. Open a pull request from `master` into `develop` and merge it with a merge commit. This brings the version bumps, compiled changelog and replaced TBD tags into `develop`. If there are conflicts, resolve them on a branch cut from `develop` with `master` merged into it, and open the pull request from that branch.

The deploy only accepts a tag on a commit `master` itself was at, not one inside a merged branch, and whose files hold the same version.

### If the deploy fails

Only run the command below for the newest version. For an older one, it can attach the wrong zip or put older code on WordPress.org.

Check whether the version is already on WordPress.org, at `https://plugins.svn.wordpress.org/give/tags/4.16.0/`. Then:

* **It isn't there, or the deploy never started:** fix the cause, then start the deploy by hand with the command below. If the fix is a code change, release a new version instead.
* **It's there, but a later step failed:** the same command is safe. It uploads nothing to WordPress.org, attaches `give.zip` to the GitHub release and posts to Slack again.
* **The released code is wrong:** release a new version. Running the deploy again never replaces a version that is already on WordPress.org, so don't move the tag.

```bash
gh workflow run release.yml --ref master -f tag=4.16.0
```

## Publishing from the release dashboard

The NX1 release dashboard runs the publishing steps above in one GitHub Action, [Deploy to WordPress.org from the release dashboard](.github/workflows/release-dashboard-deploy.yml). The dashboard starts the Action on `master` and sends the number of the release's pull request.

`master` only accepts changes through a pull request. So the run can merge the release only when the release has these three things:

* A pull request from the release branch into `master`. On the dashboard, tick **Create Review PR** when you create the release, or click **Create review PR…** in the Review menu of the release.
* The approval of that pull request on GitHub. An approval on the dashboard does not approve the pull request.
* The required checks of the pull request, all passed.

When one of these three is missing, nothing is merged or published:

* Without the pull request or its approval, the dashboard starts no deploy and says what is missing.
* With a required check that has not passed, the run fails at the merge, and its error says so.

Fix what is missing. Then click **Release Now** on the dashboard, or **Retry** when the run failed.

The run does these steps in order:

1. Runs the WordPress tests on the head commit of the pull request, because `master` does not have the release yet. The next steps start only after the tests pass.
2. Waits in the `nx1` environment for a release manager's approval. A release manager approves the deployment on the page of the run on GitHub.
3. Merges the release into `master` through the release's pull request, with a merge commit, as `github-actions[bot]`.
4. Builds the plugin and deploys it to WordPress.org.
5. Publishes the GitHub release with the version as tag and title, GitHub's generated notes and the zip attached.
6. Announces the release on Slack.

The build, the deploy and the announcement are the same steps as in the release Action. The run publishes the GitHub release after the deploy, so a failed build or deploy leaves no GitHub release behind. The run merges with the shared [release-merge action](https://github.com/stellarwp/plugin-toolbox/tree/main/.github/actions/release-merge) of stellarwp/plugin-toolbox and publishes the GitHub release with its [release-publish action](https://github.com/stellarwp/plugin-toolbox/tree/main/.github/actions/release-publish).

The run does not merge `master` back into `develop`, because `develop` only accepts pull requests too. After the release, open a pull request from `master` into `develop` and merge it with a merge commit.

To run the Action by hand once the pull request is approved and its required checks passed, start it on `master`. The `nx1` environment admits no other branch, so GitHub refuses the release job of a run started on another branch.

```bash
gh workflow run release-dashboard-deploy.yml --ref master -f branch=release/M26.jigglypuff -f version=4.16.0 -f pr=1234
```

* `branch` is the name of the release branch, and `pr` is the number of its pull request into `master`. The run fails when `pr` is not the pull request of `branch`.
* `version` becomes the tag. It has to be the version that the files of the release hold, or the run fails before anything is merged.
* A version already released, a tag without a release, or a pre-release such as `4.16.0-beta.1` is refused before anything is merged.
* A conflict between the release branch and `master` fails the run. `master` stays as it was, the pull request stays open and nothing is published.
* To resolve a conflict:
    1. Merge `master` into the release branch with a merge commit, and resolve the conflict.
    2. Push the release branch. The pull request then has no conflict.
    3. The push dismisses the approval of the pull request. Approve the pull request again, and wait for its required checks.
    4. Click **Retry** on the dashboard, or run the Action again on `master` with the same `branch`, `version` and `pr`.
* This repository deletes the head branch of a merged pull request, so GitHub deletes the release branch right after the merge. The rest of the run does not use the branch, and neither does a retry. The run reads the release from the pull request, which GitHub keeps after the merge. So a retry needs no **Restore branch**.
* Running the Action again after a failure is safe. A retry is a new run, so it runs the tests and waits for the release manager's approval again.
* On a retry, the merge finds nothing to do, and the run leaves an existing GitHub release of this version as it is. When WordPress.org already has the version, the WordPress.org step deploys nothing and makes the zip from the code that WordPress.org has.
* Until the GitHub release is published, a retry builds the commit that merged the release branch into `master`. So between the merge and the retry, merge nothing else into `master`.
* If `master` received other commits anyway, the retry tries to find the merge commit through the merged pull request of the release branch, and builds from that merge commit.
* When the retry cannot identify a valid merge commit for this release and version, the run fails before it builds anything. A commit that is not part of this release is never published under this version. The error message gives the two ways to go on: finish the release by hand at the merge commit, or release another version.
* If the run failed after the WordPress.org deploy, retry it with no change to the release. WordPress.org keeps the code of the first deploy under this version, and the retry attaches a zip of that code to the GitHub release. A change that reaches `master` now is not in that zip, so release the change as another version.
* The release it publishes does not start the release Action, so the deploy happens once.

## Hotfixes

For an urgent fix that can't wait for the normal release cycle, branch off `master` instead of `develop`, name the branch after the version, and push it. The version is the current one plus a fourth number, such as `release/4.16.0.1`. If the current version already has a fourth number, raise it: after `4.16.0.1` comes `4.16.0.2`. Then follow the same steps from step 3 of [Preparing a release](#preparing-a-release), up to and including the pull request from `master` into `develop`.

If another release branch is open, merge `master` into it as well, then build it a new release candidate.

## Post-release verification

* Verify the new version is available on WordPress.org and installs cleanly.
* Confirm automatic updates work from the previous version.
* Monitor the [support forums](https://wordpress.org/support/plugin/give) and error tracking for new issues over the next 24–48 hours.

## Setting up an add-on for the release dashboard

The NX1 release dashboard releases an add-on through three workflows of the add-on's repository,
one for each step of a release.
[impress-org/give-fee-recovery#344](https://github.com/impress-org/give-fee-recovery/pull/344) is the
example to follow. That pull request adds the three workflows, and the files that they read, to an
add-on that had none of them. Its description has the list below as a checklist and says what was
different for that add-on. It also links the onboarding guide of the release dashboard, which
explains each item.

Where that pull request and the list below differ, follow the list. Fee Recovery was set up before
item 1 asked to scan the whole repository for `@since TBD`, so its `.puprc` lists only three
directories.

| Step of a release | Workflow in the add-on | What the workflow runs |
|---|---|---|
| prepare | `release-prep.yml` | The [release-prep](https://github.com/stellarwp/plugin-toolbox/tree/main/.github/actions/release-prep) action of stellarwp/plugin-toolbox |
| RC build | `zip.yml` | The [zip-name](https://github.com/stellarwp/plugin-toolbox/tree/main/.github/actions/zip-name) and [release-zip](https://github.com/stellarwp/plugin-toolbox/tree/main/.github/actions/release-zip) actions of stellarwp/plugin-toolbox |
| deploy | `release.yml` | The shared [`release-dashboard-deploy.yml`](https://github.com/impress-org/givewp-github-actions/blob/master/.github/workflows/release-dashboard-deploy.yml) of impress-org/givewp-github-actions |

Work on a branch of the add-on, with a checkout of this repository at hand: the conversion command
of items 5 and 6 is in this repository.

### In the add-on's repository

1. Add a `.puprc`. [Fee Recovery's `.puprc`](https://github.com/impress-org/give-fee-recovery/blob/develop/.puprc)
   is a file to copy from, except for `checks.tbd`. It has:
   - `zip_name`: the name of the zip, `give-fee-recovery` for Fee Recovery.
   - The `build` and `build_dev` commands.
   - Three entries under `paths.versions`: the version constant, the plugin header and
     `Stable tag` in `readme.txt`.
   - `checks.tbd`, which says where the prepare step replaces `@since TBD` with the version. Scan
     the whole repository:

     ```json
     {
         "checks": {
             "tbd": {
                 "dirs": ["."],
                 "skip_directories": "bin|build|vendor|node_modules|.git|.github|languages|changelog",
                 "skip_files": ".min.css|.min.js|.map.js|.css|.png|.jpg|.jpeg|.svg|.gif|.ico|.md|.txt|.json|.lock|.xml"
             }
         }
     }
     ```

     `"."` is the root of the repository. pup scans every directory under it, `src`, `includes`
     and `tests` included, and also the files in the root, such as the main plugin file. So no
     other directory goes in `dirs`: a directory listed next to `"."` is scanned twice, and
     `pup check:tbd` then lists each of its placeholders twice.

     With `.md` and `.txt` in `skip_files`, the prepare step leaves `README.md` and `readme.txt`
     alone: both can hold the text `@since TBD`.

     The two lists replace pup's defaults, so each one repeats the default entries. The exception
     is `tests`, a default entry of `skip_directories` that is left out here so that pup scans the
     tests too. If the repository commits a directory of built files, add that directory to
     `skip_directories`.

   With [pup](https://github.com/stellarwp/pup) installed, `pup get-version` then prints the
   add-on's current version. The format of the file is in the
   [release-prep action's README](https://github.com/stellarwp/plugin-toolbox/tree/main/.github/actions/release-prep#what-the-repository-needs)
   and the [zip-name action's README](https://github.com/stellarwp/plugin-toolbox/tree/main/.github/actions/zip-name#what-the-repository-needs).
2. Add a `changelogger` section to `package.json`. Copy core's, with `files` pointing at the
   add-on's `readme.txt` and `"strategy": "stellarwp-readme"`. Add a `changelog/` directory with an
   empty `.gitkeep`. The changelogger deletes every entry file when it writes a release, so the
   `.gitkeep` keeps the directory in the repository.
3. Give every change that waits for a release an entry file in `changelog/`, with
   `npx @stellarwp/changelogger add`. That covers the pull requests that were merged with no
   entry. It also covers the lines that `readme.txt` lists under a `= x.y.z: TBD =` header or an
   `Unreleased` header. Move each of those lines to an entry file, then delete the header and its
   lines from `readme.txt`. The prepare step writes the entry files to `readme.txt` at release
   time.

   Commit this before item 5. The conversion stops at a header whose date it cannot read, such as
   `= x.y.z: TBD =`, and the check of item 6 compares `readme.txt` with the commit right before the
   conversion.
4. Check that `readme.txt` has LF line endings. `git ls-files --eol readme.txt` shows them. With
   CRLF line endings, the changelogger writes the version header on the `== Changelog ==` line. If
   the file has CRLF line endings, convert it to LF in a commit of its own.
5. Convert the changelog history of `readme.txt`. The changelogger writes entries as
   `= [2.20.3] 2026-10-14 =` and `* Fix - …`. An add-on's history is in Give's earlier format,
   `= 2.20.3: October 14th, 2026 =` and `* Fix: …`. Without the conversion, `readme.txt` has both
   formats from the next release on. Run this in the add-on, where `<givewp>` is the path of the
   checkout of this repository:

   ```bash
   node <givewp>/bin/convert-changelog-format.js readme.txt
   ```

   The command rewrites only the Changelog section, and compares the result with the original
   before it writes. It prints what it converted and what it compared, for example
   `116 header(s) and 369 bullet(s) converted; verified against the original: 126 version(s) and 372 entries match`.
   The first two numbers are lower when the command left some lines as they are, for example a
   header with no date.

   When the result does not match the original, the command writes nothing and lists the problems.
   Commit `readme.txt` alone, so the reviewer can skim that commit.
6. Right after that commit, compare the committed `readme.txt` with the one before the commit, and
   quote the output in the add-on's pull request. The reviewer can run the same two commands:

   ```bash
   git show HEAD~1:readme.txt > /tmp/readme-before.txt
   node <givewp>/bin/convert-changelog-format.js --verify /tmp/readme-before.txt readme.txt
   ```

7. Use `@since TBD` in the docblocks of new code. The prepare step replaces `TBD` with the version.
   If the add-on has `@unreleased` tags, replace them with `@since TBD`. Then remove the package
   that handled them, with `composer remove --dev kjohnson/since-unreleased`, and delete its
   `unreleased` script from `composer.json`.
8. Add `.puprc` and `/changelog` to `.distignore`, so the zip does not ship them.
9. Add `.github/workflows/release-prep.yml`, copied from
   [Fee Recovery's](https://github.com/impress-org/give-fee-recovery/blob/develop/.github/workflows/release-prep.yml)
   as it is.
10. Add `.github/workflows/zip.yml`, copied from
    [Fee Recovery's](https://github.com/impress-org/give-fee-recovery/blob/develop/.github/workflows/zip.yml).
    Change the POT path, the list of files that the POT file leaves out, and the Node and PHP
    versions to the add-on's. Keep the file name. The packaging bot looks for `zip.yml` first, and
    uses `generate-zip.yml` only when there is no `zip.yml`. So once `zip.yml` exists, the bot
    uses `zip.yml`, and `generate-zip.yml` can stay in the repository.
11. Rename the add-on's current `release.yml` to `deploy-on-github-release.yml`. This workflow runs
    on the `release` event, so it keeps deploying a release that is published by hand on GitHub.
    Give it the `permissions` and the `deploy-givewp-com` concurrency group of
    [Fee Recovery's file](https://github.com/impress-org/give-fee-recovery/blob/develop/.github/workflows/deploy-on-github-release.yml).
12. Add a new `release.yml`, copied from
    [Fee Recovery's](https://github.com/impress-org/give-fee-recovery/blob/develop/.github/workflows/release.yml).
    Change `plugin_slug` and `zip_name` to the values that `deploy-on-github-release.yml` passes.
    The new `release.yml` calls the shared deploy workflow of the table above. That workflow
    merges, builds, deploys to GiveWP.com, publishes the GitHub release with the zip attached,
    pushes the translations and announces on Slack. The dashboard dispatches `release.yml` for the
    deploy by default, so the dashboard needs no setting for it.
13. Check the slug of the add-on's product in Herald. The deploy also publishes the zip to Herald,
    as a version of that product, and finds the product by `plugin_slug`. Herald's Products page
    shows the slug under the product's name. If the product has another slug there, pass that slug
    as `herald_slug` in `release.yml`, as
    [impress-org/give-recurring#1263](https://github.com/impress-org/give-recurring/pull/1263) does.
    With a slug that Herald does not have, the deploy stops at the Herald step, after it wrote to
    GiveWP.com. [impress-org/givewp-github-actions#28](https://github.com/impress-org/givewp-github-actions/pull/28)
    lists the add-ons whose product has another slug.
14. Say in the add-on's `README.md` how to add a changelog entry, and that new code uses
    `@since TBD`.

The copied workflows pin each stellarwp/plugin-toolbox action to a full commit SHA. Keep those
pins.

### On GitHub

* Check that the add-on's repository has the `EDD_PRODUCT_ID` secret. The shared deploy workflow
  needs it.
* Check that the add-on's repository has a `master` branch. The review pull request of a release
  targets `master`, and the deploy merges into it. The shared deploy workflow passes
  `base-branch: master` and has no input to change the name.
* Turn off "Automatically delete head branches". With that setting on, GitHub deletes the release
  branch when the deploy merges it into `master`. A retry after a failed deploy then needs the
  release branch restored first.

### After the add-on's pull request is merged

1. Register the add-on's repository on the dashboard, with **Last released version** set to the
   version of the add-on's last release. The repository's page then shows the three workflows as
   "present".
2. Run the prepare on a throwaway branch cut from `develop`, for example
   `release/test-onboarding`:

   ```bash
   gh workflow run release-prep.yml -f branch=release/test-onboarding -f version=<next version>
   ```

   Wait for the run to finish. It leaves a `Prepare release/test-onboarding (<next version>)`
   commit on the branch.
3. Run the RC build on the same branch:

   ```bash
   gh workflow run zip.yml -f ref=release/test-onboarding -f prerelease=rc -f expected_version=<next version>
   ```

   The run has the `-rc-` zip as an artifact. With `expected_version`, the build fails when the
   branch does not hold that version yet. Delete the branch afterwards.

GitHub only dispatches a workflow that is on the default branch, so these two runs come after the
merge.

The deploy has no staging. The first release of the add-on through the dashboard is its test.

### The first release

* Cut the release branch, `release/<name>`, after the add-on's pull request is merged, so the three
  workflows are on the branch.
* After the prepare, check the commit `Prepare release/<name> (<version>)`. The version is in the
  three places of `paths.versions`, `readme.txt` has the header of the new version, and no
  `@since TBD` is left in the code.
* If the deploy is on a later day than the prepare, change the date in that `readme.txt` header on
  the release branch before the deploy.
* After the deploy, the version is on GiveWP.com, the GitHub release has the zip, and the review
  pull request shows as merged.

## Notes

* The release tooling lives in `bin/` and is built on [stellarwp/pup](https://github.com/stellarwp/pup) and [@stellarwp/changelogger](https://github.com/stellarwp/changelogger). Its own tests can be run with `composer run release:test`.
* Patch releases follow the same process — the only difference is scope and testing focus (regressions around the fix).

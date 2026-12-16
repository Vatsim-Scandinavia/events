# Version control

## Branches

Once a project is live, `main` must always be stable and safe to deploy. Clean up stale branches.

- Do not commit directly to `main`. Every change reaches `main` through a branch, usually squash-merged.
- Branch names use lowercase letters and hyphens, and make their purpose clear.

  ```
  Good: feature-mailchimp, fix-delivery-costs, updates-june-2026
  Bad:  random-things, develop
  ```

## Pull requests

Pull requests are useful for peer review, for checking that a branch merges cleanly, for squashing through the GitHub UI and for finding why a change was made later.

## Merging and rebasing

- Rebase your branch on `main` regularly to keep conflicts small.
- If a push is rejected, rebase first with `git rebase`.

## Commits

- Commit messages are descriptive and in the present tense.

  ```
  Good: Update deps, Fix VAT calculation in delivery costs
  Bad:  wip, commit, a lot, solid
  ```

- Prefer small, focused commits.

  ```
  Acceptable: Cart fixes
  Better:     Fix add to cart button
              Fix cart count on home
  ```

## Git tips

- Split your changes into separate commits with `git add -p`.
- Move recent commits to a new branch (only for commits nobody else has pulled):

  ```bash
  git branch new-branch
  git reset --hard HEAD~3
  git checkout new-branch
  ```

- Squash commits you already pushed, only if nobody else has pushed to the branch:

  ```bash
  git reset --soft <sha-before-your-commits>
  git commit -m "Your new message"
  git push --force-with-lease
  ```

- Remove references to deleted remote branches with `git remote prune origin` (add `--dry-run` to preview).

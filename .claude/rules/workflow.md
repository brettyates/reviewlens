# Workflow

How work on ReviewLens moves from spec to `main`.

1. **Spec first.** Non-trivial work starts from a spec (`docs/SPEC.md`, or `docs/specs/<name>.md`), split into phases with acceptance criteria that a command can prove: a test, a script, or a curl.
2. **One branch per effort.** Spec work happens on `spec/<name>`; other work on `feat/`, `fix/` or `chore/<slug>`. Never commit to `main` directly.
3. **Plan, then build, one phase at a time.** Each phase starts with a plan grounded in the current code, approved before building. Phases are tracked as REV issues in Linear.
4. **Tests prove the criteria.** Write tests for the behaviour each criterion describes. Never weaken, skip or delete a test to get to green; if a test is wrong, raise it.
5. **Verify.** `.claude/verify.sh` must pass before a phase is called done.
6. **Independent review.** A spec-reviewer pass checks the diff against the spec; blocking findings are fixed before the PR.
7. **PR to `main`.** Push the branch and open a PR whose body names the intent and the acceptance criteria. CI runs the same checks as verify.sh. The owner merges; the agent never merges a PR.
8. **Pause.** After each phase, the owner reviews before the next one starts.

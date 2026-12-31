## What changes, and why


## Checks

- [ ] The target is `develop` (only `develop` itself goes to `main`)
- [ ] Only files of my part are changed, or the other developer agreed
- [ ] `docs/API-CONTRACT.md` still fits, or was changed in this pull request
- [ ] `docker compose exec backend bash tests/run-parallel.sh` passes
- [ ] The changed pages were opened with the roles that use them, also on a narrow window
- [ ] New migration? It was run and is described here
- [ ] No password, `.env`, certificate, database copy or real document included

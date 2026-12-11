# Quality Verification & Local Automation

This repository is maintained as a clean, standard Git repository without `.github/` workflows or Dependabot configs. All verification checks run locally before pushing to `dev` and opening a Merge Request into `main`.

---

## 1. Local Verification Checks

| Check | Command | Purpose |
|---|---|---|
| **Documentation Linter** | `python3 scripts/lint-docs.py .` | Validates README length ($\le 150$ lines), broken links, Mermaid blocks, and secret leakage |
| **PHP Syntax Lint** | `find app -name "*.php" -exec php -l {} +` | Verifies zero PHP syntax errors across controllers, models, and configs |
| **Unit Tests (PHPUnit)** | `vendor/bin/phpunit` | Runs automated PHPUnit test suites |
| **Live API Smoke Test** | `bash scripts/smoke-test.sh http://127.0.0.1` | Verifies `/api/v1/ping`, `/api/v1/version`, auth guards, and device registration against a running stack |

---

## 2. Pre-Push Checklist (Before Pushing to `dev`)

```bash
# 1. Lint documentation
python3 scripts/lint-docs.py .

# 2. Check PHP syntax
find app -name "*.php" -exec php -l {} +

# 3. Run PHPUnit tests
vendor/bin/phpunit

# 4. (When Docker stack is running) Run live API smoke tests
bash scripts/smoke-test.sh http://127.0.0.1
```

# Contributing to P2P Copier WebApp

Thank you for checking out **P2P Copier WebApp**! This is an open-source **hobby project** currently **Work in Progress (WIP)**, engineered with a scalable containerized stack (Caddy, PHP 8.3-FPM, MySQL 8.4, Redis 7, MinIO S3). Fellow coders of all experience levels are very welcome to jump in, fix bugs, improve docs, or propose features.

## Branching Model

This repository uses a two-branch workflow:
- **`main`**: Stable, production-ready releases only.
- **`dev`**: Active integration and staging branch where all new work lands first.

All Pull Requests / Merge Requests should target **`dev`** (never `main` directly). Once changes are verified on `dev`, a maintainer opens a Merge Request from `dev` into `main`.

## How to Contribute

### Reporting Bugs & Suggesting Features
- Search existing issues first to avoid duplicates.
- Include clear steps to reproduce, expected vs. actual behavior, and environment details (OS, Docker version, browser).

### Submitting a Pull Request
1. Fork the repository and branch off **`dev`**:
   ```bash
   git checkout dev
   git checkout -b feature/my-improvement
   ```
2. Follow PSR-12 coding standards and `.editorconfig` rules.
3. If you change API routes, payloads, or schemas, update `docs/api/contract.md` and `docs/architecture/data-and-storage.md`.
4. Verify your changes locally:
   ```bash
   python3 scripts/lint-docs.py .
   vendor/bin/phpunit
   ```
5. Commit using clear, imperative messages (e.g., `feat(api): add pagination to uploaded feed`).
6. Push your branch and open a Pull Request targeting **`dev`**.

See [docs/engineering/contributing.md](docs/engineering/contributing.md) for full engineering guidelines and [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md) for community standards.

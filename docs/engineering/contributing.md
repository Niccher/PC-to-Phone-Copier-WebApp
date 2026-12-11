# Contributing Guidelines

This document outlines the contribution workflow, branch conventions, and quality standards for **P2P Copier WebApp**. This is a **Work in Progress (WIP) hobby project** designed to scale, and contributions from fellow developers are always welcome.

---

## 1. Branching Strategy

- **`main`**: Production-ready branch. Only updated via Merge Request / Pull Request from `dev`.
- **`dev`**: Active integration and staging branch where all new work is tested before merging to `main`.
- **`feature/<name>`**: New features, controllers, or UI views (branched from `dev`).
- **`bugfix/<name>`**: Bug fixes and patches (branched from `dev`).
- **`chore/<name>`**: Tooling, dependencies, and documentation updates (branched from `dev`).

---

## 2. Contribution Workflow

1. Fork or clone the repository and branch from **`dev`**:
   ```bash
   git checkout dev
   git checkout -b feature/my-feature-name
   ```
2. Implement your changes following CodeIgniter 4 best practices and PSR-12.
3. If changing API endpoints or database schemas, update:
   - `docs/api/contract.md`
   - `docs/architecture/data-and-storage.md`
4. Run documentation linting to verify no broken links or leaked secrets:
   ```bash
   python3 scripts/lint-docs.py .
   ```
5. Commit with clear, imperative messages:
   ```bash
   git commit -m "feat(api): add batch file deletion endpoint"
   ```
6. Push your branch and open a Pull Request targeting **`dev`**.

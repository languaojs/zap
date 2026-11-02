# Zap PHP Framework

This repository contains the reusable Zap PHP framework and a minimal starter app. The app homepage should remain a simple welcome message with a link to https://zap.zainurrahman.my.id; framework documentation is hosted there, not in this app.

- Use Composer namespaces and existing framework patterns. Do not hardcode local checkout paths.
- Keep changes focused and preserve the minimal starter experience unless the user requests app features or examples.
- `core/` and `CLI/` are reusable framework code; `app/` is application code.
- Litewire, Flasher, and DataGrid are first-party framework packages. Their reusable assets live under `public/assets`; do not load optional assets on pages that do not use them.
- `README.md` is user-facing setup documentation. Do not add internal recommendations to it.
- Test scripts are plain PHP files under `tests/`; run relevant smoke tests for changes.

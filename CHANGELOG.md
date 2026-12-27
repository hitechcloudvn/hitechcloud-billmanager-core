# Changelog

All notable changes to this project are documented here ([Keep a Changelog](https://keepachangelog.com), [SemVer](https://semver.org)).

## [0.1.0] - 2026-12-27

### Added
- Shared core of the HiTechCloud processing modules for ISPsystem BILLmanager 6: command-line protocol, features/error XML, BILLmanager bridge (mgrctl + database), service module (open, suspend, resume, close, prolong, setparam, sync_item, check_connection, tune_connection) and registrar module (open, transfer, prolong, update_ns, cancel_prolong, close, sync_item, get_contact_type), built on `hitechcloud/reseller`.
- File generator for the ten module repositories, catalog tool with markup.
- Protocol simulation (SQLite BILLmanager database, fake `mgrctl`, stateful mock User API) and the shared test-suites used by every module repository.

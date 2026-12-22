# Finity Labs Components

Monorepo for Finity Labs' Laravel and Filament packages. Each package can be installed individually. Packages named `fin-*` are Filament plugins; packages named `lin-*` are plain Laravel packages that the Filament ones build on.

| Package | Install |
|---|---|
| [Avatar](packages/fin-avatar) | `composer require finity-labs/fin-avatar` |
| [Codex for Filament](packages/fin-codex) | `composer require finity-labs/fin-codex` |
| [Codex for Laravel](packages/lin-codex) | `composer require finity-labs/lin-codex` |
| [Mail](packages/fin-mail) | `composer require finity-labs/fin-mail` |
| [ModalTableSelect](packages/fin-modal-table-select) | `composer require finity-labs/fin-modal-table-select` |
| [Protector](packages/fin-protector) | `composer require finity-labs/fin-protector` |
| [Sentinel](packages/fin-sentinel) | `composer require finity-labs/fin-sentinel` |
| [Support for Filament](packages/fin-support) | `composer require finity-labs/fin-support` |
| [Support for Laravel](packages/lin-support) | `composer require finity-labs/lin-support` |

See each package's README for documentation.

## Development

All package sources live under `packages/`. To run a package's tests:

```bash
cd packages/fin-avatar
composer install
vendor/bin/pest
```

## Releasing

Each package has its own version trajectory. Tags use the format `<package-name>/v<version>` and split out to the matching mirror repo with the bare version (no prefix), where Packagist picks it up.

```bash
git tag fin-avatar/v1.2.0
git push origin fin-avatar/v1.2.0
# → finity-labs/fin-avatar gets a new v1.2.0 tag
```

Packages release independently — bumping fin-mail does not touch the others.

## License

MIT

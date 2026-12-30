<p align="center"><img src="docs/presentation/images/banner-en.png" alt="HiTechCloud Reseller Core for BILLmanager: Shared PHP code of the ten HiTechCloud processing modules for BILLmanager 6"></p>

# HiTechCloud Reseller Core for BILLmanager

**English** · [Tiếng Việt](README.vi.md)

Core of the HiTechCloud processing modules for [ISPsystem BILLmanager 6](https://www.ispsystem.com/billmanager). It speaks the BILLmanager command line protocol on one side and the public User API of [my.hitechcloud.vn](https://my.hitechcloud.vn) on the other, through [hitechcloud-reseller-php](https://github.com/hitechcloudvn/hitechcloud-reseller-php) and the official SDK [hitechcloud-sdk](https://github.com/hitechcloudvn/hitechcloud-sdk). Hosting providers do not install it by hand: every module zip bundles it.

**Showcase**: [features, flow, components](docs/presentation/SHOWCASE.md) · **Overview deck**: [PowerPoint](docs/presentation/hitechcloud-billmanager-core-en.pptx), [PDF](docs/presentation/hitechcloud-billmanager-core-en.pdf)

<p align="center"><img src="docs/presentation/images/features-en.png" alt="What the core provides: Command protocol; BILLmanager bridge; Tariff resolver; Catalog tool; Module generator; Protocol simulation"></p>

## How it works

<p align="center"><img src="docs/presentation/images/flow-en.png" alt="Start → Read → Call → Finish"></p>

## Modules by service group

| Group | Repository | BILLmanager module | Product types it accepts |
|---|---|---|---|
| Cloud Server | [hitechcloud-billmanager-cloudserver](https://github.com/hitechcloudvn/hitechcloud-billmanager-cloudserver) | `pmhitechcloudcloudserver` | `hitechcloudcloudserver`, `vds` |
| Cloud GPU | [hitechcloud-billmanager-gpu](https://github.com/hitechcloudvn/hitechcloud-billmanager-gpu) | `pmhitechcloudgpu` | `hitechcloudgpu`, `vds` |
| Dedicated & Colocation | [hitechcloud-billmanager-dedicated](https://github.com/hitechcloudvn/hitechcloud-billmanager-dedicated) | `pmhitechclouddedicated` | `hitechclouddedicated`, `dedic`, `colocation` |
| Storage & Backup | [hitechcloud-billmanager-storage](https://github.com/hitechcloudvn/hitechcloud-billmanager-storage) | `pmhitechcloudstorage` | `hitechcloudstorage`, `storage`, `backupservice` |
| Hosting & Email | [hitechcloud-billmanager-hostingemail](https://github.com/hitechcloudvn/hitechcloud-billmanager-hostingemail) | `pmhitechcloudhostingemail` | `hitechcloudhostingemail`, `vhost` |
| SSL Certificates | [hitechcloud-billmanager-ssl](https://github.com/hitechcloudvn/hitechcloud-billmanager-ssl) | `pmhitechcloudssl` | `hitechcloudssl` |
| DNS Hosting | [hitechcloud-billmanager-dns](https://github.com/hitechcloudvn/hitechcloud-billmanager-dns) | `pmhitechclouddns` | `hitechclouddns`, `dnshost` |
| Software Licenses | [hitechcloud-billmanager-licenses](https://github.com/hitechcloudvn/hitechcloud-billmanager-licenses) | `pmhitechcloudlicenses` | `hitechcloudlicenses` |
| Managed & Network Services | [hitechcloud-billmanager-services](https://github.com/hitechcloudvn/hitechcloud-billmanager-services) | `pmhitechcloudservices` | `hitechcloudservices` |
| Domains (registrar) | [hitechcloud-billmanager-domains](https://github.com/hitechcloudvn/hitechcloud-billmanager-domains) | `pmhitechclouddomains` | `domain` |

## Execution protocol
BILLmanager 6 runs a processing module as a separate program: `/usr/local/mgr5/processing/pmXXX --command <command> --item <service id> --runningoperation <id>`, described by `/usr/local/mgr5/etc/xml/billmgr_mod_pmXXX.xml` ([ISPsystem: custom processing module](https://www.ispsystem.com/docs/b6c/developer-section/integration-and-extension-of-billmanager/modules/creating-modules/how-to-add-a-custom-processing-module), [registrar module](https://www.ispsystem.com/docs/b6c/developer-section/integration-and-extension-of-billmanager/modules/creating-modules/how-to-add-a-domain-registrar-module)). Each HiTechCloud module is such a program, written in PHP like ISPsystem's own PHP registrar example:

1. reads the service, its tariff and the module settings: the BILLmanager database (`item`, `itemparam`, `pricelist`, `pricelistparam`, `itemtype`, `service_profile*`) with the credentials from `mgrctl paramlist`, and `mgrctl processing.edit` for the settings (BILLmanager returns encrypted settings decrypted);
2. calls the HiTechCloud User API through [`hitechcloud/reseller`](https://github.com/hitechcloudvn/hitechcloud-reseller-php) and the official SDK [`hitechcloud/sdk`](https://github.com/hitechcloudvn/hitechcloud-sdk) (no second API client);
3. finishes with the documented BILLmanager function (`<itemtype>.open`, `domain.open`, `service.postsuspend`, `service.postresume`, `service.postclose`, `service.postprolong`, `service.postsetparam`, `service.changepricelist.rollback`, `service.saveparam`, `service.setexpiredate`, `service.setstatus`) through `mgrctl`.

On error the module prints the BILLmanager error XML once, stores it on the running operation (`runningoperation.edit`) so BILLmanager retries it, and for configuration errors (or after 10 attempts) switches the operation to manual and opens a task for the module's department (`runningoperation.setmanual`, `task.gettype`, `task.edit`).

## Command mapping (service modules)

| BILLmanager command | HiTechCloud User API | Completion |
|---|---|---|
| `features` | none (module description: product types, settings, features) | stdout |
| `check_connection` | `GET /details` with the values typed in the form | `<doc><ok/></doc>` or error |
| `tune_connection` | none (fills the select lists of the settings form) | modified form |
| `open` | `POST /order/{product}` (cycle from the order period, hostname, config options) then `POST /invoice/{id}/credit`. The upstream service id is saved as `hitechcloud_service_id`; a retry never orders twice, it only settles the open invoice | `<itemtype>.open` |
| `prolong` | `POST /service/{id}/renew` + credit payment; sent once per expiry date (retries do not renew twice) | `service.postprolong` |
| `suspend` / `resume` | Cloud Server, GPU: suspend/unsuspend every VM. Dedicated: power off/on. Other groups: **the User API has no suspension** → error + task, or (setting *Suspension = BILLmanager only*) only BILLmanager changes the status while the upstream service keeps running and stays billed | `service.postsuspend` / `service.postresume` |
| `setparam` | tariff change → `POST /service/{id}/upgrade` to the product of the new tariff (+ credit). Refused upstream → `service.changepricelist.rollback`. Add-on changes are **not** forwarded | `service.postsetparam` |
| `close` | `POST /service/{id}/cancel` at the end of the paid period (default) or immediately; already cancelled/terminated → nothing sent | `service.postclose` |
| `sync_item` | `GET /service/{id}`: upstream status and next due date saved as `hitechcloud_status`, `hitechcloud_next_due` (the BILLmanager expiry date, which is what your customer pays for, is not overwritten) | `service.saveparam` |

Registrar module: see [hitechcloud-billmanager-domains](https://github.com/hitechcloudvn/hitechcloud-billmanager-domains).

## Tariff → HiTechCloud product

For each BILLmanager tariff the module looks for the HiTechCloud product id, in this order:

1. tariff parameters `hitechcloud_product_id` and `hitechcloud_config` (JSON config options), from the tariff form `pricelist.pmhitechcloud<group>` declared in the module XML;
2. the module setting **Product map**: one line per tariff, `<tariff id>=<product id> [config options JSON]`, e.g. `12=3028 {"3656":{"21223":1}}`;
3. the tariff *internal name* when it is a number.

The order period gives the HiTechCloud billing cycle (1, 3, 6, 12, 24, 36, 48, 60 months). Use the catalog tool to see products, cycles and prices with your markup:

```bash
HITECHCLOUD_TOKEN=hbuat_... lib/hitechcloud-billmanager-cloudserver/vendor/bin/hitechcloud-billmanager-catalog cloudserver --markup=1.2 --rounding=1000
```

## Requirements

BILLmanager 6 on AlmaLinux 9 or Ubuntu 24.04, `php-cli` 8.1 or newer with `pdo_mysql`, `simplexml`, `dom`, `curl`, `mbstring`, and `proc_open` allowed (the module calls `mgrctl`). A my.hitechcloud.vn account with a personal access token (`hbuat_…`, recommended: each BILLmanager call is a new process and a token avoids a password sign-in per call) and enough account credit.

## Limitations

1. **Not run on a real BILLmanager yet.** BILLmanager is commercial, its trial needs a dedicated server (no Docker support), and none was available. The modules follow ISPsystem's documentation and PHP example; they are tested with a protocol simulation (below) and on the HiTechCloud OTE sandbox. Please test on your BILLmanager with the OTE environment first and report problems.
2. The tariff form `pricelist.pmhitechcloud<group>` follows ISPsystem's Nextcloud example; if your BILLmanager does not show it, use the *Product map* setting.
3. Standard product types (`vds`, `dedic`, `vhost`, …) may require type-specific fields when a service is opened. The custom types `hitechcloud<group>` (create them in *Products → Product types*, internal name exactly as in the table) have no such fields and are recommended.
4. Suspension, add-on changes, withdrawing a cancellation and deleting domains are not in the User API; the modules fail with a clear message (or use the explicit "BILLmanager only" setting) instead of pretending.
5. The upstream service is billed to your HiTechCloud account from its creation, whatever your customer does.
6. Not implemented: `import_pricelist`/`sync_pricelist` (tariffs are created by hand with the catalog tool), `stat`, `changepassword`, `transition_controlpanel`, domain `import`, `whois`.

## Tests

`vendor/bin/phpunit` runs unit tests and a **protocol simulation**: the generated executables are started exactly like BILLmanager starts them, against a SQLite database with BILLmanager's columns, a fake `mgrctl` that applies the documented effect of each completion function, and a stateful mock of the User API (`testing/`). CI also runs the production SQL on MySQL, PHPStan level 6, PHP_CodeSniffer (PSR-12) and gitleaks. Module repositories reuse the same suites (`HiTechCloud\BillManager\Testing\ServiceModuleTestCase`, `RegistrarModuleTestCase`).

OTE (27/12/2026, sandbox customer, every request locked to `ote.hitechcloud.vn`): the generated executables of all groups were run through the simulated BILLmanager against the real OTE API; results are listed in each module README.

## License

MIT

## Project documents

[License](LICENSE) · [Security policy](SECURITY.md) · [Contributing](CONTRIBUTING.md) · [Code of conduct](CODE_OF_CONDUCT.md) · [Support](SUPPORT.md) · [Changelog](CHANGELOG.md)

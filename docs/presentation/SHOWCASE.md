<p align="center"><img src="images/banner-en.png" alt="HiTechCloud Reseller Core for BILLmanager"></p>

# HiTechCloud Reseller Core for BILLmanager: showcase

**English** · [Tiếng Việt](SHOWCASE.vi.md) · [Back to README](../../README.md)

Shared PHP code of the ten HiTechCloud processing modules for BILLmanager 6.

Download: [PowerPoint](hitechcloud-billmanager-core-en.pptx) · [PDF](hitechcloud-billmanager-core-en.pdf)

## One protocol layer for ten modules

| Before | With this project |
| --- | --- |
| Each module would reimplement the BILLmanager protocol | Runner handles commands, XML and errors for all of them |
| A crashed operation leaves no trace for the billing team | The error is stored on the operation and later becomes a task |
| Testing needs a dedicated BILLmanager server | A simulation runs the real executables in CI |

## What the core provides

<img src="images/features-en.png" alt="Command protocol; BILLmanager bridge; Tariff resolver; Catalog tool; Module generator; Protocol simulation">

## What happens when BILLmanager runs a command

<img src="images/flow-en.png" alt="Start → Read → Call → Finish">

## What is in the repository

| Part | What it does |
| --- | --- |
| src/Runner.php, src/Xml/ | Command line entry, features and error XML |
| src/Billing/ | Database reads and mgrctl calls |
| src/Module/ | ServiceModule and RegistrarModule |
| src/ProductResolver.php | Tariff to HiTechCloud product |
| bin/ | Catalog tool and module generator |
| testing/ + src/Testing/ | Simulated BILLmanager and shared test suites |

## Work on the core

1. Clone the repository and run composer update
2. Run PHPUnit: unit tests and the protocol simulation
3. List a product group with the catalog tool

```bash
git clone \
  https://github.com/hitechcloudvn/hitechcloud-billmanager-core
cd hitechcloud-billmanager-core
composer update
vendor/bin/phpunit

# products, cycles and marked-up prices of a group
export HITECHCLOUD_TOKEN=hbuat_...
bin/hitechcloud-billmanager-catalog cloudserver \
  --markup=1.2 --rounding=1000
```

## Status and limits

- **Not run on a real BILLmanager yet.** It follows the ISPsystem documentation, is tested by simulation and was run on OTE
- **Not in the User API.** Suspension outside servers, add-on changes, withdrawing a cancellation, deleting domains
- **Not implemented.** Tariff import and sync, statistics, password change, domain import, whois
- **Requirements.** BILLmanager 6 on AlmaLinux 9 or Ubuntu 24.04, php-cli 8.1+

## Deck preview

[<img src="images/deck-en.png" alt="Deck preview">](hitechcloud-billmanager-core-en.pdf)

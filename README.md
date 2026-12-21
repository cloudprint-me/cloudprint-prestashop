<a href="https://cloudprint.me/"><img src="https://raw.githubusercontent.com/cloudprint-me/.github/main/assets/logo.svg" alt="CloudPrint" width="56" height="56"></a>

# CloudPrint for PrestaShop

[![CI](https://github.com/cloudprint-me/cloudprint-prestashop/actions/workflows/ci.yml/badge.svg?branch=main&event=push)](https://github.com/cloudprint-me/cloudprint-prestashop/actions/workflows/ci.yml?query=branch%3Amain) [![License: AFL-3.0](https://img.shields.io/badge/license-AFL--3.0-blue.svg)](https://github.com/cloudprint-me/cloudprint-prestashop/blob/main/LICENSE)
[![Coverage 89.01%](https://img.shields.io/badge/coverage-89.01%25-blue)](https://github.com/cloudprint-me/cloudprint-prestashop/actions/workflows/ci.yml?query=branch%3Amain)

Print invoices, delivery slips and packing slips from the PrestaShop back office. Send packing slips in batches or automatically when orders reach a status you choose.

[Documentation](https://cloudprint.me/docs/) · [Account](https://my.cloudprint.me/) · [Shop guide](https://github.com/cloudprint-me/cloudprint-prestashop/blob/main/docs/shop.md)

![PrestaShop sends a PDF to CloudPrint. CloudPrint Agent delivers it to your printer.](https://raw.githubusercontent.com/cloudprint-me/.github/main/assets/print-flow.jpg)

## Install

Use **PrestaShop 9.2.x** with PHP cURL enabled. Build the ZIP with Git and Python 3. If you have the source, run the last two commands from its root.

```sh
git clone --depth 1 https://github.com/cloudprint-me/cloudprint-prestashop.git
cd cloudprint-prestashop
python3 dev/package.py
python3 dev/package.py --check
```

In **Modules → Module Manager → Upload a module**, upload `dist/cloudprint.zip`. Enable CloudPrint for each shop that will use it.

## Preview without printing

Open a test order in **Orders**. Choose **CloudPrint → Order printing → Packing slip → Open PDF file**. Check the items and quantities. This works before you connect an account or issue an invoice.

## Connect a printer

1. Ask your operator or [CloudPrint support](mailto:support@cloudprint.me) for the connection service’s HTTPS address. Have your host set `CPPS_PUBLIC_URL` to that address in the shop’s PHP environment and reload the PHP workers.
2. [Set up CloudPrint Agent](https://cloudprint.me/docs/getting-started/) on a computer that can already print locally.
3. In **Module Manager → CloudPrint → Configure**, select your shop and **Account region**. Click **Sign in to CloudPrint** and approve access with the account you used for the agent.
4. Check **Connected account**, select an **Online** printer and choose **Save printer**. Leave automatic printing **Off** for now.

![Install CloudPrint Agent, link the computer to your account and select a printer.](https://raw.githubusercontent.com/cloudprint-me/.github/main/assets/agent-setup.jpg)

## Send a test page

**Test print** immediately sends a real A4 page without order data. Click it once when ready. A job ID confirms acceptance. Check the job in your [account](https://my.cloudprint.me/) and the page at the printer.

To print an order document, review the PDF, check **Printer for this job** and click **Print document**.

After a timeout, check your account before [retrying the same job](https://github.com/cloudprint-me/cloudprint-prestashop/blob/main/docs/shop.md#retry-a-job). The module reuses the original PDF and printer. **Print another copy** starts a new job.

[Batch printing](https://github.com/cloudprint-me/cloudprint-prestashop/blob/main/docs/shop.md#print-a-batch) · [Automatic printing](https://github.com/cloudprint-me/cloudprint-prestashop/blob/main/docs/shop.md#enable-automatic-printing) · [Troubleshooting](https://cloudprint.me/docs/troubleshooting/) · [Issues](https://github.com/cloudprint-me/cloudprint-prestashop/issues) · [Security](https://github.com/cloudprint-me/.github/blob/main/SECURITY.md)

## License

Copyright (c) 2026 CAR SOLUTIONS NETWORK SPÓŁKA Z OGRANICZONĄ ODPOWIEDZIALNOŚCIĄ<br>
Licensed under the Academic Free License version 3.0

The license covers the CloudPrint module, tests, build tools and documentation in this repository. It does not cover the CloudPrint service or grant trademark rights.

See the [license terms](https://github.com/cloudprint-me/cloudprint-prestashop/blob/main/LICENSE). The bundled Onest fonts retain their [SIL Open Font License](https://github.com/cloudprint-me/cloudprint-prestashop/blob/main/cloudprint/views/assets/Onest-OFL.txt).

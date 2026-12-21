# Printing from PrestaShop

[Install the module and connect a printer](https://github.com/cloudprint-me/cloudprint-prestashop/blob/main/README.md#install) · [CloudPrint account](https://my.cloudprint.me/) · [Troubleshooting](https://cloudprint.me/docs/troubleshooting/)

## Set up each shop

In **Modules → Module Manager**, choose **Configure** for CloudPrint. If you use multistore, select the shop first. Each shop has its own connected account, printer, packing slip template and automatic printing rule. After switching accounts, save a printer and set up the rule again.

- To preview a document, an employee needs access to the shop and permission to view CloudPrint and orders.
- To print an order or a batch, the employee also needs permission to edit orders.
- To connect a shop, save a printer, send a test page or change the template or printing rule, the employee needs permission to configure CloudPrint.

If sign-in fails, open the back office on the shop’s HTTPS domain. Ask your host to check that the shop’s PHP workers can read `CPPS_PUBLIC_URL`. If the printer is missing, check **Connected account**, make sure CloudPrint Agent is running and choose **Refresh**.

The default API and sign-in addresses are `https://public-api.cloudprint.me` and `https://my.cloudprint.me`. If your operator provides custom addresses, your host must set matching `CPPS_API_URL` and `CPPS_ACCOUNT_URL` values on the shop and the connection service. Use HTTPS origins such as `https://api.example.org:8443`, without credentials, paths, queries or fragments.

Before changing either address, check pending jobs in the original account and disconnect the shop. Sign in again after the change. To retry a pending job, restore its original addresses and use the same account.

## Choose a document

Open an order and choose **CloudPrint → Order printing**. Use **Order document** to select the document by number and date.

| Document | What to check |
| --- | --- |
| Packing slip | Check the product variants, SKUs and quantities. A slip is available even before invoicing. |
| Invoice or delivery slip | Select an issued document. If an order has several delivery slips, you can also open a combined PDF. |
| Shipment delivery slip | For a split order, select a parcel marked as packed or shipped to print only the items in it. |
| Return form or credit slip | Choose the approved return or the specific credit slip, including a partial credit. |

Invoices and delivery slips use PrestaShop’s PDF templates for the shop and preserve the order’s language and currency. Previewing a PDF leaves the order unchanged. The module does not generate carrier labels.

Check the PDF and select **Printer for this job**. **Print document** sends one copy in A4 portrait format. Choosing a different printer here leaves the shop’s default printer unchanged.

## Customize a packing slip

To help warehouse staff find products, add photos and shelf locations to the slip.

1. From the order preview, open **Print language settings** and find **Packing slip template**.
2. Enable **Storage location** and **Product photo**.
3. Under **Order to preview**, select a recent order. Click **Preview PDF** to check the draft without saving or printing.
4. Choose **Save template** to apply the changes to this shop and return to the document.

You can also select product features and include the **Customer note**. Private staff notes stay out of the PDF. **Print language** defaults to the shop language when supported. **Language** changes the module interface for the current employee.

## Print a batch

1. Select orders in the **Orders** list and choose **CloudPrint · Print selected packing slips** from the bulk actions. This opens a review page.
2. Choose **Open PDF file** to check each new slip. Confirm the printer for each shop. Pending jobs keep their original printer.
3. Click **Print selected packing slips** to send the jobs. Check each order’s job ID or error. If you select the same orders again, the module skips jobs with a confirmed ID.

## Enable automatic printing

Save a printer, choose a status under **Print the packing slip when the order reaches this status** and click **Apply**. The first time an order reaches that status, CloudPrint sends the slip **without another prompt**. A manually printed slip can still print automatically later.

If the order reached that status before you enabled the rule, returning to it does not trigger a print. Choose **Off** and **Apply** to stop future automatic printing. You can still retry a pending job from the order.

## Retry a job

Check the original job in your [CloudPrint account](https://my.cloudprint.me/) and at the printer first. A job ID means CloudPrint accepted the request. **Print another copy** creates a new job, so use it only when you want an extra copy.

After a timeout or missing confirmation, the module keeps the original PDF, printer and idempotency key. A retry uses all three even if you changed the default printer or template. If CloudPrint rejects a later attempt, the original job stays pending.

- **Order or automatic job** — reopen the same order and document. Use **Print document** for the pending job.
- **Batch** — select the orders again, review the results and submit the remaining slips.
- **Test page** — use the same employee login, shop and CloudPrint account. Click **Test print** again only if the page says the job already exists. After confirmation, another click sends a new test page.

| Error | What to do |
| --- | --- |
| CloudPrint rejected the first PDF submission (HTTP 400, 413, 415 or 422) | Correct the document, reopen the preview and check the printer and paper settings. You can choose a different printer. |
| Conflict (HTTP 409) | Check the original job in the account that submitted it. |
| Too many requests (HTTP 429) | Wait before retrying the same job. |

## Protect order data

Preview links expire after 30 minutes. Reopen the print page to get a fresh link. The shop database holds preview files and keeps unconfirmed PDFs until the module records a valid receipt. Restrict access to the database and backups.

Disable the module to pause use and keep settings and job records. Before uninstalling, check pending jobs and choose **Disconnect store** for each shop. Uninstalling clears local settings, previews and job records across all shops. CloudPrint can still process jobs it already accepted.

## Verify the build

From the source root, use PHP 8.4 CLI, Python 3 and `sha256sum` to lint the PHP files, rebuild the ZIP and check its contents and checksum.

```sh
sh dev/check.sh
sha256sum -c dist/SHA256SUMS
```

The [CI workflow](https://github.com/cloudprint-me/cloudprint-prestashop/blob/main/.github/workflows/ci.yml) installs the ZIP in a disposable PrestaShop 9.2.0 shop with MySQL 8.0. It tests installation, removal, PDF generation and printing with simulated HTTP responses.

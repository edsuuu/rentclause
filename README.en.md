# rentclause

Residential rent in Brazil, from contract to receipt, for people who rent directly. The landlord drafts the lease, both sides sign it, each month's charge is created automatically, and a receipt is issued when the payment arrives. Landlord and tenant each get their own area in the browser. The interface and the documents are in Brazilian Portuguese, and the rules follow Brazilian law.

> **Read this before using it with a real lease**
>
> - **Payments are simulated.** Nothing is charged.
> - **Asaas, the real payment provider, was never tested with a real account.** It was only checked against responses built from its documentation.
> - **Signatures are simple electronic signatures.** They do not verify identity documents and do not use an ICP-Brasil certificate.
> - **A lawyer must review the lease template.**

## Install

You need PHP 8.4 (with `pdo_sqlite`, `gd`, `exif` and `mbstring`), Composer and Node 24.

```sh
git clone https://github.com/edsuuu/rentclause.git
cd rentclause
composer setup
composer serve
```

Open <http://127.0.0.1:4760> and sign in as `locador@example.com` (landlord) or `moradora@example.com` (tenant). The password is `senha de teste`. Emails are not sent: they go to `storage/logs/mail.log`.

The [Portuguese README](README.md) has the full guide. [MIT license](LICENSE), with third-party notices in [NOTICE](NOTICE).

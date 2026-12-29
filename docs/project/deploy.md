# Deploying to AWS EC2

How the site at https://thetuckercollection.com was first deployed, step
by step: what ran, where, and why. Then the trade-offs behind each choice.

**Where things ran:**

| Label       | Meaning                                                             |
| ----------- | ------------------------------------------------------------------- |
| **AWS**     | The AWS web console, in a browser                                   |
| **GoDaddy** | GoDaddy's website, in a browser                                     |
| **Mac**     | Terminal on your Mac                                                |
| **Server**  | Terminal on the EC2 server, after `ssh` (prompt `ubuntu@ip-...:~$`) |

## 1. Domain (GoDaddy)

Bought `thetuckercollection.com` (renews at $22.99/year). Skipped every
add-on except free domain privacy, which hides your contact details from
the public WHOIS lookup.

`tuckercollection.com` was taken, and a hyphen or `.store` would send
visitors who type the `.com` by habit to someone else's page.

## 2. Server (AWS)

**EC2 → Launch instance**, with these choices:

| Setting                          | Choice                                               | Why                                                                                                             |
| -------------------------------- | ---------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| Region                           | us-east-2 (Ohio)                                     | Assigned by the new account; speed difference is negligible                                                     |
| OS                               | Ubuntu 24.04 LTS                                     | Most tutorials use it; security updates until 2029                                                              |
| Architecture                     | 64-bit (x86)                                         | Must match the `t3` family                                                                                      |
| Size                             | t3.small (2 vCPU, 2 GB)                              | Ubuntu + Docker + Postgres + PHP workers need ~1 GB; installs need more. A micro (1 GB) would run out of memory |
| Key pair                         | ED25519, `.pem`                                      | Smaller, faster and harder to misuse than RSA                                                                   |
| Security group                   | SSH from **My IP** only; HTTP + HTTPS from anywhere  | Customers need 80/443; nobody else needs SSH                                                                    |
| Disk                             | 25 GB gp3, **encrypted** (default `aws/ebs` KMS key) | 8 GB fills up with Docker images; encryption is free and the database holds customer addresses                  |
| AWS service access / IAM profile | Off                                                  | Least privilege: add a narrow role later (S3 backups)                                                           |
| Termination protection           | On                                                   | Deleting the server would delete the database                                                                   |
| Credit specification             | Standard                                             | Unlimited can bill extra for CPU bursts                                                                         |
| Metadata                         | V2 only, hop limit 2                                 | V2 blocks a credential-leak attack; 2 lets Docker containers reach it                                           |

Everything else stayed at its default.

**Elastic IP:** EC2 → Elastic IPs → Allocate → Associate with the
instance. The address is `3.20.122.21`. Without it, the IP changes when
the server stops.

## 3. DNS (GoDaddy)

Domain → DNS → edit the **A** record for `@` to `3.20.122.21`, TTL 600.
Kept the `www` CNAME pointing at `@`. DNS turns the name into the server's
address.

## 4. Key file (Mac)

```bash
mv ~/Downloads/tucker-collection-key.pem ~/.ssh/
chmod 400 ~/.ssh/tucker-collection-key.pem
```

`ssh` refuses keys that other users can read, hence `chmod 400`.

## 5. Log in (Mac)

```bash
ssh -i ~/.ssh/tucker-collection-key.pem ubuntu@3.20.122.21
```

## 6. Prepare the server (Server)

```bash
sudo apt update && sudo apt upgrade -y        # security updates
curl -fsSL https://get.docker.com | sudo sh   # Docker's official installer
sudo usermod -aG docker ubuntu                # run docker without sudo
exit                                          # log out and back in for the group change
docker --version && docker compose version    # check
```

## 7. Production Docker setup (Mac, committed to the repo)

| File                | Purpose                                                                                                                                                                                                                                                                                                             |
| ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Dockerfile`        | Builds the app: PHP extensions, Composer packages, the Vue/CSS bundle. Node only exists in the build stage                                                                                                                                                                                                          |
| `compose.prod.yaml` | Runs 5 containers: `app` (web + HTTPS), `queue` (emails; a failed one is retried after 30 s, then 2 min), `scheduler` (releases expired holds, requests the hourly analytics run, deletes chat questions older than 90 days), `analytics` (the [pipeline](../../analytics/README.md)'s worker, 256 MB cap), `pgsql` |
| `docker/php.ini`    | Upload limits matching the art-piece form                                                                                                                                                                                                                                                                           |
| `.dockerignore`     | Keeps `.env`, `node_modules`, `vendor` and tests out of the image                                                                                                                                                                                                                                                   |

Sail (`compose.yaml`) is for local development only.

## 8. Code and settings (Server)

```bash
git clone https://github.com/matthewMadore/tucker-collection.git
cd tucker-collection
openssl rand -hex 24      # database password; goes in .env only
vim .env                  # production settings (see below)
```

`.env` must be **inside** `~/tucker-collection`. Docker Compose reads it
from the folder it runs in; the "variable is not set" warnings meant it
was in the wrong folder.

Production `.env` settings that differ from local: `APP_ENV=production`,
`APP_DEBUG=false`, `APP_URL=https://thetuckercollection.com`,
`SERVER_NAME` (the domains FrankenPHP requests certificates for),
`DB_HOST=pgsql` (the container's name), `SESSION_SECURE_COOKIE=true`,
the email settings in [Email](#email-amazon-ses), and Stripe **test** keys with `SHOP_ENABLED=true`
(selling is being tested; the "under construction" banner stays up).
Logging is set in
`compose.prod.yaml`, not `.env` (see [Logs](#logs-server)). Optional:
`ANTHROPIC_API_KEY` turns on the chat's AI step, and
`CHAT_MONTHLY_BUDGET` caps it (dollars a month, default 5); see
[chat.md](chat.md#settings). After changing `.env`, run the deploy script again
(`./scripts/deploy.sh`): the deploy caches the config
(`php artisan optimize`), so a restart alone keeps the old values.

## 9. Build and start (Server)

```bash
docker compose -f compose.prod.yaml build
docker compose -f compose.prod.yaml run --rm --no-deps app php artisan key:generate --show
vim .env                  # paste the key into APP_KEY=
docker compose -f compose.prod.yaml up -d
docker compose -f compose.prod.yaml exec app php artisan migrate --force
docker compose -f compose.prod.yaml ps
```

- `--show` prints the key instead of writing it into the container's copy of `.env`
- `--no-deps` skips starting Postgres just to print a key
- `--force` is required to migrate when `APP_ENV=production`
- The queue restarted until the migration created its `jobs` table

## Email (Amazon SES)

The store's emails (order confirmations, shipped and refunded notices,
new orders, contact messages, error alerts) go out through Amazon SES in
us-east-2, over SMTP, so Laravel needs no extra package. Until this is
set up, `MAIL_MAILER=log` writes them to the log instead of sending.

**1. The domain (SES console, us-east-2):** Identities → Create identity
→ Domain `thetuckercollection.com`, Easy DKIM (RSA 2048) on. Under
"Custom MAIL FROM domain", use `mail.thetuckercollection.com`.

**2. DNS (GoDaddy → Domain → DNS):** add the records SES lists. GoDaddy's
"Name" field leaves off `.thetuckercollection.com`.

| Type  | Name                       | Value                                                | Why                                     |
| ----- | -------------------------- | ---------------------------------------------------- | --------------------------------------- |
| CNAME | `xxxx._domainkey` (3 rows) | `xxxx.dkim.amazonses.com` (copy from SES)            | DKIM: proves the mail is really from us |
| MX    | `mail`                     | `feedback-smtp.us-east-2.amazonses.com`, priority 10 | Bounces for the MAIL FROM domain        |
| TXT   | `mail`                     | `v=spf1 include:amazonses.com ~all`                  | SPF: SES may send for `mail.`           |

The existing `_dmarc` record stays. SES shows "Verified" once the records
are found (minutes to an hour).

**3. Leave the sandbox:** Account dashboard → Request production access.
A new account can only send to addresses it has verified; the request
(mail type "Transactional", the website, "order confirmations and
shipping notices to buyers who placed an order; a few a week; bounces
and complaints go to SES's suppression list") is usually approved
within a day. Meanwhile, verify your own address (Identities → Email
address) to test.

**4. SMTP credentials:** SMTP settings → Create SMTP credentials (makes an
IAM user that can only send mail). Copy the username and password once.

**5. `.env` on the server**, then `./scripts/deploy.sh`:

```ini
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=email-smtp.us-east-2.amazonaws.com
MAIL_PORT=587
MAIL_USERNAME=<SMTP username>
MAIL_PASSWORD=<SMTP password>
MAIL_FROM_ADDRESS=orders@thetuckercollection.com
MAIL_FROM_NAME="The Tucker Collection"
MAIL_REPLY_TO_ADDRESS=<the store's real inbox>
```

`orders@` receives nothing (the domain has no inbox), so buyer emails
set `MAIL_REPLY_TO_ADDRESS` as their reply-to: a buyer's reply reaches
the store instead of bouncing. Contact-form emails reply to the visitor.

**6. Test:** a test purchase with your own (verified) address as the
buyer: the confirmation arrives, Reply goes to the store's inbox, and the
admins get the new-order email.

## Automatic deploys (CD)

A push to `main` deploys itself once CI passes: the `deploy` job in
[tests.yml](../../.github/workflows/tests.yml) runs after the `ci` job.

```
git push → CI (lint, types, tests) → ✅ → GitHub logs in to AWS (OIDC)
        → AWS Systems Manager runs on the server:
          git pull --ff-only && ./scripts/deploy.sh
          (rebuild, restart, migrate, photo copies, prune old images)
        → GitHub checks https://thetuckercollection.com/up
```

- **No AWS keys in GitHub.** GitHub gets a short-lived token per run. The
  IAM role `tucker-collection-github-deploy` trusts only
  `repo:matthewMadore/tucker-collection:ref:refs/heads/main`, and its one
  inline policy allows `ssm:SendCommand` only on this instance with the
  `AWS-RunShellScript` document (plus reading the result).
- **No SSH.** The server's `amazon-ssm-agent` (preinstalled on Ubuntu)
  runs the command; the instance role `tucker-collection-ec2-ssm`
  (`AmazonSSMManagedInstanceCore`) lets it talk to Systems Manager.
- **GitHub settings** (Settings → Secrets and variables → Actions →
  Variables; none are secret): `AWS_DEPLOY_ROLE_ARN`, `AWS_REGION`
  (`us-east-2`), `EC2_INSTANCE_ID`.
- Each deploy rebuilds, migrates, caches config/routes/events/views
  (`php artisan optimize`) and makes missing photo copies
  ([deploy.sh](../../scripts/deploy.sh)).
- One deploy at a time (`concurrency`); a failed deploy fails the job, and
  the log shows the server's output.
- Requires the AWS paid plan with advanced features (IAM identity
  providers and Systems Manager aren't on the free plan).
- Later: build the image in GitHub, push it to ECR, and have the server
  only pull it, so builds stop needing the server's memory (then a
  t3.micro may be enough).

## Day-to-day commands (Server)

```bash
cd ~/tucker-collection
docker compose -f compose.prod.yaml ps                    # what's running
docker compose -f compose.prod.yaml logs app --tail 50    # web server output (errors: see Logs)
docker compose -f compose.prod.yaml exec -it app php artisan app:create-user
docker compose -f compose.prod.yaml logs analytics --tail 50          # pipeline runs
docker compose -f compose.prod.yaml exec analytics tucker-analytics status

# Deploy by hand (normally automatic, see above)
git pull --ff-only && ./scripts/deploy.sh
```

**Importing eBay listings:** in Seller Hub, Reports → Downloads → Create
report → **All active listings** (CSV). Copy it to the server (`scp`),
then, with `alias dc='docker compose -f compose.prod.yaml'`:

```bash
dc exec -T app php artisan app:import-ebay-listings - --dry-run < listings.csv
dc exec -T app php artisan app:import-ebay-listings - < listings.csv
```

The dry run saves nothing and prints the counts per show and any pieces
already on the site whose old title is an eBay title. Each listing
becomes a **draft** with the eBay price, the eBay title as its
description, the show when the title names one, and its eBay item number
(the admin piece page links to the listing, to match photos). Already
imported listings are skipped, so it's safe to run again
([ImportEbayListingsCommand](../../app/Console/Commands/ImportEbayListingsCommand.php)).

## Logs (Server)

| What                                                       | Where                                                       | Kept                             |
| ---------------------------------------------------------- | ----------------------------------------------------------- | -------------------------------- |
| Errors and warnings (incl. failed logins, Stripe problems) | `storage/logs/laravel-YYYY-MM-DD.log` on the storage volume | 14 days, one file a day          |
| Admin changes and account events                           | the **Activity** page (`audit_entries` table)               | forever (small)                  |
| Analytics runs                                             | `tucker-analytics status`, and the Stats page for admins    | in `pipeline_runs`               |
| Container output (web server, worker, Postgres)            | `docker compose ... logs <service>`                         | 3 × 10 MB, and reset each deploy |

The log level is `info`, and the daily rotation and Docker's size caps are
set in `compose.prod.yaml`, so they apply whatever the server's `.env`
says. The log file lives on the storage volume because a deploy recreates
the containers, and Docker drops a container's output when it does.

```bash
cd ~/tucker-collection
docker compose -f compose.prod.yaml exec app sh -c 'ls storage/logs'           # which days
docker compose -f compose.prod.yaml exec app sh -c 'tail -50 storage/logs/laravel-$(date +%F).log'
docker compose -f compose.prod.yaml exec app sh -c 'grep -h "Failed login" storage/logs/*.log | tail'
```

**Slow queries:** the database logs any query over 0.5 s, and keeps
per-query totals; see [schema.md](schema.md#query-statistics). A deploy
that changes the database's settings restarts it (a few seconds).

**Error alerts:** when the site hits an unexpected error (one that shows
a 500 page, not a 404 or a form error), every admin gets an email with
the error, the page (method and path, never the query string, which can
hold an order link's signature) and which day's log has the details. At
most one email an hour for the same error, and a failed alert email is
logged without breaking the error page
([ErrorAlerts](../../app/Services/ErrorAlerts.php),
[ErrorAlertTest](../../tests/Feature/ErrorAlertTest.php)). Failed
analytics runs don't email; they show on the Stats page for admins. A
bad chat API key does email (the chat itself just offers the store).

The old single `storage/logs/laravel.log` (from before daily files) stops
growing and can be deleted. Shipping logs off the server (CloudWatch or
S3) is left until the server's own logs aren't enough.

## Trade-offs

| Choice                                    | Instead of                            | Gained                                                    | Gave up                                                                                                                                    |
| ----------------------------------------- | ------------------------------------- | --------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ |
| One EC2 server                            | Elastic Beanstalk, ECS, Lightsail     | Full control, simple to reason about, real EC2 experience | Manual setup; one server is a single point of failure                                                                                      |
| Postgres in Docker on the same server     | RDS                                   | ~$15–30/month cheaper, one place to look                  | Backups, upgrades and failover are on you                                                                                                  |
| FrankenPHP (Caddy built in)               | Nginx + PHP-FPM + Certbot             | One container serves PHP and renews HTTPS automatically   | Less common than Nginx, so fewer tutorials                                                                                                 |
| Build the image on the server             | Build in CI and push to a registry    | No registry needed                                        | Builds use the server's CPU and memory; a bad build happens on the live machine                                                            |
| `.env` file on the server                 | AWS Parameter Store / Secrets Manager | Simple                                                    | Secrets live in a file; rotating them is manual                                                                                            |
| Push → CI → SSM runs `git pull` + rebuild | SSH from CI, blue-green deploys       | Every deploy tested first; no AWS keys or SSH in GitHub   | A few seconds of downtime per deploy; one push is one deploy                                                                               |
| No staging server                         | A second server to try deploys first  | ~$20/month and its upkeep saved                           | A bad deploy reaches the live site (revert and push to undo; a revert can't undo a migration that drops data, so additive migrations only) |
| Database queue                            | Redis + Horizon                       | No extra service                                          | Fine at this volume, slower at high volume                                                                                                 |

## Still to do

- [ ] Backups: nightly `pg_dump` + uploaded images, copied to S3 (and home lab)
- [x] Stripe **test** keys and `SHOP_ENABLED=true` (first test purchase worked, 2026-12-13)
- [ ] Real email ([Amazon SES](#email-amazon-ses)), the rest of the test-mode checks ([checkout.md](checkout.md#known-gaps)), then live keys
- [x] Health check: the `queue` and `scheduler` containers skip the web check
- [ ] Upgrade the AWS free plan before it ends (~157 days from 2026-12-11)
- [x] CI on every push, and automatic deploys (see [Automatic deploys](#automatic-deploys-cd))
- [ ] Optional: `ANTHROPIC_API_KEY` for the chat's AI step, with a spend
      limit in the Anthropic console as well
- [ ] Until backups exist: an EBS snapshot of the server's disk (EC2 →
      Volumes → Create snapshot) after big uploads

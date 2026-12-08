# PetSystem V3

A web application for a pet shop and veterinary clinic, built as a real freelance project: client and pet records, services, appointments and visits, with separate access for administration, reception and veterinarians.

[Guia de instalação em português](docs/setup.md)

## Table of contents about the project

- [Overview](#overview)
- [Technology stack](#technology-stack)
- [Architecture](#architecture)
- [Features](#features)
- [Engineering notes](#engineering-notes)
- [Roles and permissions](#roles-and-permissions)
- [Screenshots](#screenshots)
- [Getting started](#getting-started)
- [Testing and build](#testing-and-build)
- [Documentation](#documentation)
- [Known limitations](#known-limitations)
- [Roadmap](#roadmap)
- [Author](#author)

## Overview

PetSystem V3 is the successor to PetSystem V2. It was rebuilt as a Laravel REST API and a separate React application, with session-based authentication, authorization enforced on the backend, and a SQLite demo environment.
This repository documents the implemented scope together with its validation evidence. Final acceptance is still in progress.

## Technology stack

| Layer | Technologies |
| --- | --- |
| Backend | PHP, Laravel , Laravel Sanctum  |
| Frontend | React , Vite , Axios |
| Local demo database | SQLite |
| Testing | PHPUnit 11 and `node:test` |

## Architecture

```text
React 18 + Vite  ──(Axios, session cookie + CSRF)──>  Laravel 12 REST API  ──>  SQLite (demo)
   frontend/                                           backend/ (Sanctum)
```

```text
backend/    Laravel API: controllers, form requests, models, migrations, seeders, tests
frontend/   React client: features, shared components, pages, routes, services
scripts/    Project verification and read-only demo inspection
docs/       Setup, backup, security and validation guides (Portuguese)
```

## Features

- Session login and logout, CSRF protection, and blocking of inactive users.
- Clients and pets with a record, history, and a six-digit public code for each pet.
- Services with price, duration, and activation/deactivation by the administrator.
- Assigned veterinarians, optional for legacy appointments, with overlap checks for both the pet and the professional.
- Appointments with confirmation, cancellation, and rescheduling with a reason, plus overlap checking for the same pet.
- Clinical handoff from reception to an authenticated veterinarian. Reception records payment after completion.
- Administrator-only team management and an audit trail for changes to appointments, visits and user access.
- Visits (attendances), either walk-in or started from a confirmed appointment, with clinical notes, completion, and a recorded amount and payment method.
- Dashboard with counters, today's upcoming appointments, monthly revenue, and a seven-day revenue chart, all based on completed visits.
- Search and server-side pagination on the appointment schedule, with filters by date and veterinarian, with validation and loading, error, and empty states.
- Responsive side navigation with text labels, active-section indication, and keyboard focus.

Payment is an internal record only: there is no bank processing, no payment-provider integration, and no tax-document issuing. Revenue is the sum of completed visits and does not reconcile actual receipts.

## Engineering notes

- **Authorization lives in the API.** Laravel Gates and route middleware decide what each role may do. The interface mirrors those rules but is never the barrier.
- **Role-based response redaction.** A middleware removes financial fields from veterinarian responses and clinical notes from receptionist responses, including nested histories.
- **Safer scheduling.** The overlap check runs again inside the write transaction, with pessimistic row locking on database drivers that support it.
- **Historical accuracy.** Appointments and visits keep the price and duration of the services at the time they were recorded, so later price changes do not rewrite past records.
- **Isolated tests.** PHP tests run on in-memory SQLite and never touch the demo database.

## Roles and permissions

Permissions are enforced by the API in addition to the interface controls.

| Operation | Administrator (`admin`) | Reception (`receptionist`) | Veterinarian (`veterinarian`) |
| --- | --- | --- | --- |
| View, create, and edit clients and pets | Yes | Yes | Yes |
| Delete clients/pets without blocking links | Yes | Yes | No |
| View services | Yes | Yes | Yes, without price |
| Create, edit, and delete/deactivate services | Yes | No | No |
| View, create, and edit appointments | Yes | Yes | Yes |
| Delete appointments | Yes | No | No |
| View and start visits | Yes | Yes | Yes |
| Edit clinical notes and complete a visit | Yes | No | Yes |
| Record amounts and payment; view revenue | Yes | Yes | No |
| Delete visits | No | No | No |

The basic pet record, allergies, and operational alerts are shared by all three roles. When a veterinarian completes a visit, a clinical note is required; under the current rule, an administrator may complete a visit without one. Visits are permanent records.

## Screenshots

Real screenshots of the interface, provided by the owner and reviewed before publication. The examples show generic names; no personal contact details, credentials, or sensitive clinical data were identified. The images are unedited.

### Dashboard

Operational indicators and the financial area of the administrator profile.

![PetSystem V3 administrator dashboard](docs/img/dashboard.png)

### Appointments

Search, date filter, and a list of sample appointments.

![Appointments with search and date filter](docs/img/agendamentos.png)

### Visits

The visits screen in its empty state, with access to the registration form.

![Visits screen with no records yet](docs/img/atendimentos.png)

### Pets

Pet list with public code, species, breed, and owner.

![Pet list with sample owners](docs/img/pets.png)

### Veterinarian profile

The veterinarian's dashboard, with operational indicators and no financial area.

![Veterinarian dashboard without financial indicators](docs/img/veterinario.png)

## Getting started

In the examples below, replace `C:\path\to\Petsystemv3` with the path to your copy of the project.

### Requirements

The commands below use Windows CMD. Install PHP 8.2+ with the extensions required by Composer and SQLite, Composer 2, Node.js 20+ and npm. Make these commands available on your PATH.

### Install dependencies

Install from the lockfiles, inside your copy of the project:

```bat
cd /d C:\path\to\Petsystemv3\backend
composer install
composer check-platform-reqs
cd ..\frontend
npm.cmd ci
```

### Configure the demo environment

On a fresh installation, copy [backend/.env.demo.example](backend/.env.demo.example) to `backend/.env.demo`. Set `DB_DATABASE` to the absolute path of `backend/database/petsystem_demo.sqlite` **in your copy**, and generate an application key only if `APP_KEY` is empty. Keep `APP_ENV=demo`, `DB_CONNECTION=sqlite`, and an empty `DB_URL`. The `.env.demo` file is private and is not tracked by Git.

Follow the [setup guide](docs/setup.md) to prepare a new database or to check an existing one. Preserve existing databases and keys, and take a backup before updating a demo that holds important data. Do not run `composer setup`, `migrate:fresh`, or seeders against an existing persistent database.

### Run with two CMD terminals

Once dependencies, environment, and database are ready, start Laravel in terminal 1:

```bat
cd /d C:\path\to\Petsystemv3\backend
php artisan --env=demo serve --host=127.0.0.1 --port=8000
```

Start React/Vite in terminal 2:

```bat
cd /d C:\path\to\Petsystemv3\frontend
npm.cmd run dev -- --host 127.0.0.1 --port 5173 --strictPort
```

Open `http://127.0.0.1:5173`; the API listens at `http://127.0.0.1:8000/api` by default. Use the same hostname for the whole session. Press Ctrl+C in each terminal to stop the servers.

### Create a demo account

From `backend`, run `php artisan --env=demo petsystem:create-user`. Choose a role and enter the password when prompted.

## Testing and build

After installing dependencies, run this command from the project root:

```sh
node scripts/verificar.mjs
```

It runs PHPUnit on isolated in-memory SQLite, then runs the frontend tests and production build. A failed check returns a nonzero exit code. For frontend checks alone, run `npm run verify` from `frontend`. The build goes to `frontend/dist`.

## Documentation

The guides below are written in Portuguese.

- [Installation, demo environment, and startup troubleshooting](docs/setup.md)
- [Clinical workflow, QA and rollout](docs/revisao-atendimento.md)
- [Validation results and open items](docs/homologacao.md)

The scripts directory contains the project verifier and a read-only demo database inspection tool. Never publish `.env` files, SQLite files, logs, backups, passwords, or real client data.

## Known limitations

- The local demo is not a validated production deployment. Hosting, HTTPS, secure cookies, disabled debug mode, infrastructure, and real backup restoration each need their own validation.
- Client-side pagination has not been validated for large data volumes or high concurrency.
- Before rollout, confirm the payment timing and audit retention period with the clinic.
- Screenshots demonstrate the interface; they do not replace the API authorization tests or full functional acceptance.

The `v1.0.0` release is subject to final validation and owner acceptance. This repository does not claim deployment or production readiness.

## Roadmap

- Define and validate the production environment: hosting, HTTPS, database, and backups.
- Internal notifications for the clinical team.

## Author

**Natan da Luz Cândido** — [LinkedIn](https://www.linkedin.com/in/natandaluz/)

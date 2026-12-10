# Changelog

All notable changes to this project are documented in this file.

## [Unreleased]

### Fixed

- Request logs no longer contain the Daraja `access_token` or the OpenAPI `output_SessionID`; both are now redacted like the other credentials.

## [1.0.0] - 2026-09-30

### Added

- Safaricom Daraja driver: STK push and query, C2B register/simulate, B2C (v3), B2B, B2B Express Checkout, account balance, transaction status, reversal, Dynamic QR, KRA tax remittance and M-Pesa Ratiba standing orders.
- Vodacom M-Pesa OpenAPI driver for Tanzania, DRC and Lesotho: C2B, B2C, B2B, reversal and transaction status.
- Multi-account configuration, PSR-16 token caching, PSR-3 logging with redaction and safe retry policy.
- Typed callback objects and exceptions.
- Laravel 12/13 integration: service provider, facade, callback routes and events, C2B validation hook, callback token and IP allow-list, `mpesa:register-urls` command.

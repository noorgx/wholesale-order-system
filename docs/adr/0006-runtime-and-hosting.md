# 6. Octane on FrankenPHP, AWS ECS Fargate, RDS MySQL, ElastiCache Valkey

Date: 2026-12-14. Status: accepted.

## Decision

- One image (Dockerfile), three roles: web (`octane:frankenphp`), worker (`horizon`), scheduler (`schedule:work`). Octane keeps the framework booted between requests, which removes most of PHP's per-request boot cost.
- AWS eu-central-1 with Terraform: ECS Fargate on ARM64 behind an ALB (TLS 1.3 policy), RDS MySQL 8.4 Multi-AZ with RDS-managed password in Secrets Manager, ElastiCache Valkey 8 with TLS and auth (noeviction so queued jobs are never dropped), private S3 bucket for invoice PDFs, CloudWatch alarms tied to SLOs, deploy circuit breaker with rollback.
- Data tier subnets have no route to the internet; tasks reach customers' webhook endpoints through NAT.

## Options not taken

- Laravel Forge or Vapor: faster to start, but the showcase is the infrastructure as code.
- Kubernetes: more moving parts than three services need.

## Cost (my estimate from AWS list prices, eu-central-1, not a quote)

About 350 USD a month for the Terraform defaults: 2 web + 1 worker + 1 scheduler Fargate tasks about 90, RDS db.t4g.medium Multi-AZ about 130, ElastiCache 2 x cache.t4g.small about 50, ALB about 25, NAT gateway about 40, plus small S3, CloudWatch and Secrets Manager. Single-AZ RDS and one cache node roughly halve the data tier for a staging copy.

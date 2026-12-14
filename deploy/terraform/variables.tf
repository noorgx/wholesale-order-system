variable "region" {
  type    = string
  default = "eu-central-1"
}

variable "environment" {
  type    = string
  default = "prod"
}

variable "image" {
  description = "Container image (ECR URI with tag) built from the repo Dockerfile."
  type        = string
}

variable "domain_name" {
  description = "Public host name, for example orders.example.com."
  type        = string
}

variable "certificate_arn" {
  description = "ACM certificate for domain_name, in the same region."
  type        = string
}

variable "alarm_email" {
  type = string
}

variable "web_count" {
  description = "Web tasks. The load test (README) shows one 1 vCPU task handles about 250 order writes/s."
  type        = number
  default     = 2
}

variable "worker_count" {
  type    = number
  default = 1
}

variable "db_instance_class" {
  type    = string
  default = "db.t4g.medium"
}

variable "cache_node_type" {
  type    = string
  default = "cache.t4g.small"
}

terraform {
  required_version = ">= 1.9"

  required_providers {
    aws    = { source = "hashicorp/aws", version = "~> 6.75" }
    random = { source = "hashicorp/random", version = "~> 3.7" }
  }

  # Remote state: fill in and run `terraform init -backend-config=...`.
  # backend "s3" {}
}

provider "aws" {
  region = var.region

  default_tags {
    tags = { Project = "wholesale-orders", Environment = var.environment, ManagedBy = "terraform" }
  }
}

data "aws_availability_zones" "available" {
  state = "available"
}

locals {
  name = "wholesale-${var.environment}"
  azs  = slice(data.aws_availability_zones.available.names, 0, 2)
}

# Public subnets: ALB and NAT only. Private: tasks. Database subnets: RDS and cache, no route out.
module "vpc" {
  source  = "terraform-aws-modules/vpc/aws"
  version = "~> 6.9"

  name             = local.name
  cidr             = "10.40.0.0/16"
  azs              = local.azs
  public_subnets   = ["10.40.0.0/24", "10.40.1.0/24"]
  private_subnets  = ["10.40.10.0/23", "10.40.12.0/23"]
  database_subnets = ["10.40.20.0/24", "10.40.21.0/24"]

  enable_nat_gateway                   = true
  single_nat_gateway                   = true
  create_database_subnet_group         = true
  create_elasticache_subnet_group      = true
  elasticache_subnets                  = ["10.40.30.0/24", "10.40.31.0/24"]
  enable_dns_hostnames                 = true
  enable_flow_log                      = true
  create_flow_log_cloudwatch_log_group = true
  create_flow_log_cloudwatch_iam_role  = true
}

resource "aws_security_group" "alb" {
  name   = "${local.name}-alb"
  vpc_id = module.vpc.vpc_id

  ingress {
    description = "HTTPS"
    from_port   = 443
    to_port     = 443
    protocol    = "tcp"
    cidr_blocks = ["0.0.0.0/0"]
  }
  ingress {
    description = "HTTP, redirected to HTTPS"
    from_port   = 80
    to_port     = 80
    protocol    = "tcp"
    cidr_blocks = ["0.0.0.0/0"]
  }
  egress {
    from_port   = 0
    to_port     = 0
    protocol    = "-1"
    cidr_blocks = [module.vpc.vpc_cidr_block]
  }
}

resource "aws_security_group" "app" {
  name   = "${local.name}-app"
  vpc_id = module.vpc.vpc_id

  ingress {
    description     = "Octane from the ALB only"
    from_port       = 8000
    to_port         = 8000
    protocol        = "tcp"
    security_groups = [aws_security_group.alb.id]
  }
  egress {
    description = "HTTPS out: customer webhooks (https only), AWS APIs, ECR"
    from_port   = 443
    to_port     = 443
    protocol    = "tcp"
    cidr_blocks = ["0.0.0.0/0"]
  }
}

# Separate rules: inline references both ways (app -> data, data -> app) form a cycle.
resource "aws_vpc_security_group_egress_rule" "app_to_mysql" {
  security_group_id            = aws_security_group.app.id
  description                  = "MySQL in the data subnets"
  ip_protocol                  = "tcp"
  from_port                    = 3306
  to_port                      = 3306
  referenced_security_group_id = aws_security_group.data.id
}

resource "aws_vpc_security_group_egress_rule" "app_to_valkey" {
  security_group_id            = aws_security_group.app.id
  description                  = "Valkey in the data subnets"
  ip_protocol                  = "tcp"
  from_port                    = 6379
  to_port                      = 6379
  referenced_security_group_id = aws_security_group.data.id
}

resource "aws_security_group" "data" {
  name   = "${local.name}-data"
  vpc_id = module.vpc.vpc_id

  ingress {
    description     = "MySQL from tasks"
    from_port       = 3306
    to_port         = 3306
    protocol        = "tcp"
    security_groups = [aws_security_group.app.id]
  }
  ingress {
    description     = "Valkey from tasks"
    from_port       = 6379
    to_port         = 6379
    protocol        = "tcp"
    security_groups = [aws_security_group.app.id]
  }
}

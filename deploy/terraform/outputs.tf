output "alb_dns_name" {
  description = "Point domain_name here (CNAME or Route 53 alias)."
  value       = aws_lb.this.dns_name
}

output "cluster" {
  value = aws_ecs_cluster.this.name
}

output "invoices_bucket" {
  value = aws_s3_bucket.invoices.id
}

output "migrate_command" {
  description = "Run before switching traffic to a new image. Migrations are expand-then-contract."
  value       = "aws ecs run-task --cluster ${aws_ecs_cluster.this.name} --launch-type FARGATE --task-definition ${aws_ecs_task_definition.role["scheduler"].family} --network-configuration 'awsvpcConfiguration={subnets=[${join(",", module.vpc.private_subnets)}],securityGroups=[${aws_security_group.app.id}]}' --overrides '{\"containerOverrides\":[{\"name\":\"scheduler\",\"command\":[\"php\",\"artisan\",\"migrate\",\"--force\"]}]}'"
}

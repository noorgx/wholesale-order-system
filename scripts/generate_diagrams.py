"""Writes docs/diagrams/architecture.drawio (9 pages). Run: python scripts/generate_diagrams.py
Export: draw.io -x -f png -p <page, from 1> -o docs/diagrams/<n>.png docs/diagrams/architecture.drawio
"""

import pathlib
from xml.sax.saxutils import escape

OUT = pathlib.Path(__file__).resolve().parent.parent / "docs" / "diagrams" / "architecture.drawio"

# One color meaning on every page
OURS = "#1971C2"  # built in this repo
EXT = "#E8590C"  # outside systems and people's tools
DATA = "#2B8A3E"  # data stores, queues, caches
INFRA = "#495057"  # hosting, CI, network
RED = "#C92A2A"  # failure path
GREY = "#868E96"
FILL = {OURS: "#E7F5FF", EXT: "#FFF4E6", DATA: "#EBFBEE", INFRA: "#F1F3F5", RED: "#FFF5F5"}

# AWS architecture icon colors (official categories)
AWS_COMPUTE = "#ED7100"
AWS_DB = "#C925D1"
AWS_STORAGE = "#7AA116"
AWS_NET = "#8C4FFF"
AWS_SEC = "#DD344C"
AWS_MGMT = "#E7157B"
AWS_APP = "#E7157B"


class Page:
    def __init__(self, key, name, w=1500, h=900):
        self.key, self.name, self.w, self.h = key, name, w, h
        self.cells, self.n = [], 1

    def id(self):
        self.n += 1
        return f"{self.key}{self.n}"

    def add(self, style, value="", x=0, y=0, w=120, h=60, parent="1", edge=False, src=None, tgt=None, points=None):
        cid = self.id()
        a = f'id="{cid}" value="{escape(value, {chr(34): "&quot;"})}" style="{style}" parent="{parent}"'
        if edge:
            a += ' edge="1"' + (f' source="{src}"' if src else "") + (f' target="{tgt}"' if tgt else "")
            pts = ""
            if points:
                pts = '<Array as="points">' + "".join(f'<mxPoint x="{px}" y="{py}"/>' for px, py in points) + "</Array>"
            geo = f'<mxGeometry relative="1" as="geometry">{pts}</mxGeometry>'
        else:
            a += ' vertex="1"'
            geo = f'<mxGeometry x="{x}" y="{y}" width="{w}" height="{h}" as="geometry"/>'
        self.cells.append(f"<mxCell {a}>{geo}</mxCell>")
        return cid

    def title(self, text, sub=""):
        self.add("text;html=1;fontSize=20;fontStyle=1;align=left;verticalAlign=middle;", text, 40, 16, 1000, 32)
        if sub:
            self.add("text;html=1;fontSize=12;fontColor=#495057;align=left;verticalAlign=middle;", sub, 40, 46, 1300, 22)

    def box(self, label, x, y, w, h, color, bold=False, size=12):
        return self.add(
            f"rounded=1;arcSize=8;html=1;whiteSpace=wrap;fillColor={FILL.get(color, '#FFFFFF')};strokeColor={color};"
            f"strokeWidth=1.5;fontSize={size};{'fontStyle=1;' if bold else ''}",
            label, x, y, w, h,
        )

    def db(self, label, x, y, w=120, h=74, color=DATA):
        return self.add(
            f"shape=cylinder3;boundedLbl=1;backgroundOutline=1;size=10;html=1;whiteSpace=wrap;fillColor={FILL[color]};"
            f"strokeColor={color};strokeWidth=1.5;fontSize=11;",
            label, x, y, w, h,
        )

    def queue(self, label, x, y, w=150, h=48):
        return self.add(
            f"shape=mxgraph.basic.layered_rect;dx=8;html=1;whiteSpace=wrap;fillColor={FILL[DATA]};strokeColor={DATA};"
            "strokeWidth=1.5;fontSize=11;",
            label, x, y, w, h,
        )

    def redis(self, label, x, y, size=54):
        # Official Redis logo shape from the draw.io "mscae" / "cisco" set is not stable; use the AWS ElastiCache icon.
        return self.aws("elasticache_for_redis", label, x, y, AWS_DB, size)

    def group(self, label, x, y, w, h, color, dashed=True):
        return self.add(
            f"rounded=1;arcSize=3;html=1;fillColor=none;{'dashed=1;' if dashed else ''}strokeColor={color};strokeWidth=2;"
            f"verticalAlign=top;align=left;spacingLeft=10;spacingTop=4;fontStyle=1;fontColor={color};fontSize=12;",
            label, x, y, w, h,
        )

    def aws_group(self, kind, label, x, y, w, h, stroke, dashed=False):
        icons = {"cloud": "group_aws_cloud_alt", "region": "group_region", "vpc": "group_vpc2",
                 "public": "group_security_group", "private": "group_security_group", "az": None}
        icon = icons.get(kind)
        style = (
            f"points=[];outlineConnect=0;html=1;whiteSpace=wrap;fontSize=12;fontStyle=1;container=1;collapsible=0;"
            f"recursiveResize=0;shape=mxgraph.aws4.group;grIcon=mxgraph.aws4.{icon};strokeColor={stroke};fillColor=none;"
            f"verticalAlign=top;align=left;spacingLeft=30;fontColor={stroke};{'dashed=1;' if dashed else 'dashed=0;'}"
            if icon else
            f"rounded=0;html=1;fillColor=none;dashed=1;strokeColor={stroke};verticalAlign=top;align=center;fontColor={stroke};fontSize=12;fontStyle=1;"
        )
        return self.add(style, label, x, y, w, h)

    def aws(self, res, label, x, y, color, size=54):
        return self.add(
            f"sketch=0;outlineConnect=0;fontColor=#232F3E;gradientColor=none;fillColor={color};strokeColor=#ffffff;dashed=0;"
            f"verticalLabelPosition=bottom;verticalAlign=top;align=center;html=1;fontSize=11;fontStyle=0;aspect=fixed;"
            f"shape=mxgraph.aws4.resourceIcon;resIcon=mxgraph.aws4.{res};labelBackgroundColor=#FFFFFF;",
            label, x, y, size, size,
        )

    def person(self, label, x, y):
        return self.add(
            "shape=umlActor;verticalLabelPosition=bottom;verticalAlign=top;html=1;outlineConnect=0;fontSize=12;"
            "strokeColor=#343A40;fillColor=#FFFFFF;",
            label, x, y, 30, 56,
        )

    def arrow(self, s, t, label="", color=GREY, dashed=False, points=None, both=False):
        return self.add(
            f"edgeStyle=orthogonalEdgeStyle;rounded=1;html=1;endArrow=block;endFill=1;strokeColor={color};strokeWidth=1.5;"
            f"fontSize=10;labelBackgroundColor=#FFFFFF;{'dashed=1;' if dashed else ''}{'startArrow=block;startFill=1;' if both else ''}",
            label, edge=True, src=s, tgt=t, points=points,
        )

    def line(self, s, t, label=""):
        return self.add(f"endArrow=none;html=1;strokeColor={GREY};fontSize=10;labelBackgroundColor=#FFFFFF;", label, edge=True, src=s, tgt=t)

    def text(self, label, x, y, w=300, h=24, size=11, bold=False, color="#212529", align="left"):
        return self.add(
            f"text;html=1;whiteSpace=wrap;align={align};verticalAlign=middle;fontSize={size};fontColor={color};"
            f"{'fontStyle=1;' if bold else ''}",
            label, x, y, w, h,
        )

    def legend(self, x, y):
        self.text("Legend", x, y, 120, 20, 12, True)
        for i, (c, t) in enumerate([(OURS, "Built in this repo"), (EXT, "Outside system / user tool"),
                                    (DATA, "Data store / queue / cache"), (INFRA, "Hosting / CI / network"),
                                    (RED, "Failure path")]):
            self.add(f"rounded=1;html=1;fillColor={FILL[c]};strokeColor={c};strokeWidth=1.5;", "", x, y + 26 + i * 22, 16, 14)
            self.text(t, x + 24, y + 21 + i * 22, 190, 22, 11)

    def table(self, title, fields, x, y, color=DATA, w=240):
        h = 26 + 16 * len(fields)
        cid = self.add(
            f"swimlane;fontStyle=1;startSize=26;fillColor={FILL.get(color, '#fff')};strokeColor={color};html=1;fontSize=12;",
            title, x, y, w, h,
        )
        self.add("text;html=1;align=left;verticalAlign=top;spacingLeft=6;fontSize=10;whiteSpace=wrap;",
                 "<br>".join(fields), 0, 26, w, h - 26, parent=cid)
        return cid

    def state(self, label, x, y, color=OURS, w=150, h=50):
        return self.add(
            f"rounded=1;arcSize=30;html=1;whiteSpace=wrap;fillColor={FILL[color]};strokeColor={color};fontSize=11;",
            label, x, y, w, h,
        )

    def dot(self, x, y):
        return self.add("ellipse;html=1;fillColor=#212529;strokeColor=none;", "", x, y, 20, 20)

    def xml(self):
        edges = [c for c in self.cells if 'edge="1"' in c]
        others = [c for c in self.cells if 'edge="1"' not in c]
        body = '<mxCell id="0"/><mxCell id="1" parent="0"/>' + "".join(edges + others)
        return (
            f'<diagram id="{self.key}" name="{escape(self.name)}"><mxGraphModel dx="{self.w}" dy="{self.h}" grid="1" gridSize="10" '
            f'guides="1" tooltips="1" connect="1" arrows="1" fold="1" page="1" pageScale="1" pageWidth="{self.w}" '
            f'pageHeight="{self.h}" math="0" shadow="0"><root>{body}</root></mxGraphModel></diagram>'
        )


pages = []

# ---------- 1. System context ----------
p = Page("ctx", "1 System context", 1400, 760)
p.title("System context (C4 level 1)", "Who uses the wholesale system and what it talks to")
buyer = p.person("Customer buyer", 90, 200)
erp = p.box("<b>Customer ERP</b><br>REST API client,<br>webhook receiver", 40, 420, 180, 70, EXT)
staff = p.person("Staff: sales, warehouse,<br>accounts, admin", 1240, 300)
sys_ = p.box("<b>Wholesale Order System</b><br>catalog with tier prices, orders,<br>stock reservations, invoices, reports",
             470, 280, 380, 120, OURS, size=13)
mail = p.box("<b>Email (SES / SMTP)</b><br>order confirmations,<br>invites", 520, 560, 180, 66, EXT)
bank = p.box("<b>Bank</b><br>customer pays invoice<br>(marked paid by accounts)", 900, 560, 190, 66, EXT)
p.arrow(buyer, sys_, "1. portal (HTTPS): browse, cart, order", points=[(105, 330)])
p.arrow(erp, sys_, "2. REST /api/v1 (bearer token)", points=[(360, 455), (360, 360)])
p.arrow(sys_, erp, "3. signed webhooks", dashed=True, points=[(520, 470), (130, 470)])
p.arrow(staff, sys_, "4. admin panel /admin")
p.arrow(sys_, mail, "5. SMTP")
p.arrow(bank, staff, "payment advice", dashed=True, points=[(1255, 593)])
p.legend(1100, 80)
pages.append(p)

# ---------- 2. Containers ----------
p = Page("con", "2 Containers", 1560, 860)
p.title("Containers (C4 level 2)", "One Laravel image, three roles. Numbers follow one order from cart to webhook")
p.group("wholesale-orders image (Laravel 13, PHP 8.5)", 320, 90, 860, 620, OURS)
web = p.box("<b>Web</b><br>Octane on FrankenPHP<br>portal (Inertia + Vue)<br>admin (Filament)<br>REST API /api/v1",
            360, 140, 240, 130, OURS)
valkey = p.redis("Valkey 8<br>queues, cache,<br>sessions, locks", 720, 178)
wk = p.box("<b>Worker</b><br>Horizon<br>queues: outbox, webhooks,<br>documents, mail", 900, 150, 240, 110, OURS)
mysql = p.db("<b>MySQL 8.4</b><br>orders, stock, invoices,<br>outbox, idempotency keys", 380, 520, 200, 100)
s3 = p.db("<b>S3</b><br>invoice PDFs<br>(private)", 1010, 340, 130, 80)
sch = p.box("<b>Scheduler</b><br>outbox sweep 10 s<br>expire held orders 5 min<br>prune keys hourly", 900, 520, 240, 100, OURS)
browser = p.box("Buyer browser", 40, 150, 150, 46, EXT)
erp = p.box("Customer ERP", 40, 230, 150, 46, EXT)
admin = p.box("Staff browser", 40, 310, 150, 46, EXT)
hook = p.box("Customer webhook<br>endpoint", 1320, 150, 170, 60, EXT)
smtp = p.box("SES / SMTP", 1320, 250, 170, 50, EXT)
p.arrow(browser, web, "1. HTTPS", points=[(270, 173), (270, 170)])
p.arrow(erp, web, "1. REST + token", points=[(270, 253), (270, 215)])
p.arrow(admin, web, "HTTPS", points=[(300, 333), (300, 250)])
p.arrow(web, mysql, "2. one transaction:<br>order, reserve, outbox row")
p.arrow(web, valkey, "3. dispatch")
p.arrow(valkey, wk, "4. pop job")
p.arrow(wk, mysql, "5. outbox, deliveries", points=[(960, 470), (520, 470)])
p.arrow(wk, hook, "6. POST, signed")
p.arrow(wk, smtp, "6. mail", points=[(1240, 230), (1240, 275)])
p.arrow(wk, s3, "6. PDF", points=[(1075, 300)])
p.arrow(sch, mysql, "expire, prune", dashed=True)
p.arrow(sch, valkey, "re-dispatch missed outbox", dashed=True, points=[(940, 440), (747, 440)])
p.legend(1320, 520)
pages.append(p)

# ---------- 3. Deployment (AWS) ----------
p = Page("dep", "3 Deployment (AWS)", 1640, 1000)
p.title("Deployment: AWS eu-central-1", "Terraform: deploy/terraform. Two AZs; tasks in private subnets; data tier has no route out")
users = p.person("Buyers, staff,<br>ERP clients", 40, 420)
p.aws_group("cloud", "AWS account", 140, 80, 1460, 880, "#232F3E")
p.aws_group("region", "eu-central-1", 170, 120, 1150, 820, "#00A4A6", dashed=True)
p.aws_group("vpc", "VPC 10.40.0.0/16", 200, 160, 1090, 760, AWS_NET)
p.aws_group("public", "Public subnets (2 AZ)", 230, 200, 1030, 130, "#7AA116")
alb = p.aws("application_load_balancer", "ALB :443<br>TLS 1.3", 300, 230, AWS_NET)
nat = p.aws("nat_gateway", "NAT gateway", 900, 230, AWS_NET)
p.aws_group("private", "Private subnets: ECS Fargate (ARM64), sg app :8000 from ALB only", 230, 360, 1030, 220, "#147EBA")
web = p.aws("fargate", "web x2-8<br>Octane, autoscale CPU 60%", 300, 410, AWS_COMPUTE)
wk = p.aws("fargate", "worker<br>Horizon", 560, 410, AWS_COMPUTE)
sch = p.aws("fargate", "scheduler", 800, 410, AWS_COMPUTE)
ecs = p.aws("ecs", "ECS cluster<br>circuit breaker rollback", 1060, 410, AWS_COMPUTE)
p.aws_group("private", "Database subnets (no internet route), sg data: 3306 / 6379 from app only", 230, 610, 1030, 200, "#147EBA")
rds = p.aws("rds_mysql_instance", "RDS MySQL 8.4<br>Multi-AZ, encrypted, TLS", 300, 660, AWS_DB)
cache = p.aws("elasticache_for_redis", "ElastiCache Valkey 8<br>2 nodes, failover, TLS + auth", 620, 660, AWS_DB)
s3 = p.aws("s3", "S3 invoices<br>private, SSE, versioned", 1370, 230, AWS_STORAGE)
sm = p.aws("secrets_manager", "Secrets Manager<br>APP_KEY, DB password", 1370, 380, AWS_SEC)
cw = p.aws("cloudwatch_2", "CloudWatch<br>logs, alarms (SLO)", 1370, 530, AWS_MGMT)
sns = p.aws("sns", "SNS alerts<br>email", 1370, 680, AWS_APP)
ses = p.aws("simple_email_service", "SES mail", 1370, 820, AWS_APP)
ecr = p.aws("ecr", "ECR image", 1060, 660, AWS_COMPUTE)
p.arrow(users, alb, "1. HTTPS 443", points=[(80, 257)])
p.arrow(alb, web, "2. HTTP 8000", points=[(327, 380)])
p.arrow(web, rds, "3. MySQL TLS 3306")
p.arrow(web, cache, "3. TLS 6379", points=[(327, 600), (647, 600)])
p.arrow(wk, cache, "jobs")
p.arrow(sch, cache, "", points=[(827, 620), (690, 620)])
p.arrow(wk, nat, "webhooks out", points=[(587, 345), (927, 345)])
p.arrow(wk, s3, "PDF put", points=[(600, 352), (1340, 352), (1340, 257)])
p.arrow(ecs, sm, "secrets at start", dashed=True)
p.arrow(ecs, cw, "logs", dashed=True, points=[(1087, 557)])
p.arrow(cw, sns, "")
p.arrow(wk, ses, "mail", dashed=True, points=[(587, 900), (1397, 900)])
p.arrow(ecr, ecs, "pull", dashed=True)
pages.append(p)

# ---------- 4. Data flow ----------
p = Page("flow", "4 Data flow", 1660, 820)
p.title("Data flow: place order", "Writes go through one transaction; everything slow leaves through the outbox")
cart = p.box("Cart / ERP<br>lines + Idempotency-Key", 40, 200, 160, 60, EXT)
place = p.box("<b>PlaceOrder</b><br>price (tier, volume)<br>credit check<br>allocate warehouses", 260, 180, 190, 100, OURS)
idem = p.db("idempotency_keys<br>(user, key) unique", 270, 70, 170, 70)
cust = p.db("customers<br>row lock", 560, 70, 140, 66)
stock = p.db("stock_levels<br>UPDATE ... WHERE<br>on_hand - reserved >= qty", 540, 190, 200, 90)
ledger = p.db("stock_movements<br>(ledger)", 565, 370, 150, 70)
orders = p.db("orders, lines,<br>allocations, history", 830, 196, 170, 80)
outbox = p.db("outbox_messages", 1100, 200, 150, 70)
q = p.queue("Valkey queue: outbox,<br>webhooks, documents, mail", 1080, 372, 200, 54)
relay = p.box("<b>RelayOutboxMessage</b><br>route by type", 1380, 370, 200, 60, OURS)
hookd = p.db("webhook_deliveries<br>(outbox_id, customer) unique", 1380, 500, 200, 70)
pdf = p.db("S3 invoice PDF", 1380, 200, 170, 70)
cache = p.redis("report cache<br>version bump", 328, 440)
p.arrow(cart, place, "1. POST")
p.arrow(place, idem, "2. claim key")
p.arrow(place, cust, "3. FOR UPDATE", points=[(420, 160), (500, 160), (500, 103)])
p.arrow(place, stock, "4. reserve")
p.arrow(stock, orders, "5. order rows")
p.arrow(stock, ledger, "ledger row")
p.arrow(orders, outbox, "6. outbox")
p.arrow(outbox, q, "7. after commit")
p.arrow(q, relay, "8. job")
p.arrow(relay, hookd, "9. fan-out, then POST")
p.arrow(relay, pdf, "invoice.issued: PDF", dashed=True)
p.arrow(place, cache, "10. bump version", dashed=True)
p.text("All of 2 to 6 commit or roll back together. Stock rows are updated in id order, so two orders never deadlock on each other. "
       "Reports read MySQL through Cache::flexible (fresh 60 s, stale 600 s, one refresh at a time); keys carry the version, so any order change invalidates them.",
       40, 620, 1000, 50, 11)
p.legend(1380, 620)
pages.append(p)

# ---------- 5. Sequence ----------
p = Page("seq", "5 Sequence", 1560, 1000)
p.title("Sequence: order, ship, webhook, with the failure path", "Happy path above; red box shows retries, breaker and DLQ")
lanes = [("Buyer / ERP", EXT), ("Web (API)", OURS), ("MySQL", DATA), ("Valkey", DATA), ("Worker", OURS), ("Customer endpoint", EXT)]
xs = {}
for i, (name, color) in enumerate(lanes):
    x = 60 + i * 240
    xs[name] = x + 80
    p.box(f"<b>{name}</b>", x, 80, 160, 40, color)
    cid = p.id()
    p.cells.append(
        f'<mxCell id="{cid}" value="" style="endArrow=none;dashed=1;html=1;strokeColor={GREY};" parent="1" edge="1">'
        f'<mxGeometry relative="1" as="geometry"><mxPoint x="{x + 80}" y="120" as="sourcePoint"/>'
        f'<mxPoint x="{x + 80}" y="980" as="targetPoint"/></mxGeometry></mxCell>'
    )


def m(a, b, y, label, ret=False, color="#212529"):
    style = (f"html=1;endArrow={'open' if ret else 'block'};endFill={0 if ret else 1};strokeColor={color};fontSize=10;"
             f"labelBackgroundColor=#FFFFFF;{'dashed=1;' if ret else ''}")
    cid = p.id()
    p.cells.append(
        f'<mxCell id="{cid}" value="{escape(label)}" style="{style}" parent="1" edge="1"><mxGeometry relative="1" as="geometry">'
        f'<mxPoint x="{xs[a]}" y="{y}" as="sourcePoint"/><mxPoint x="{xs[b]}" y="{y}" as="targetPoint"/></mxGeometry></mxCell>'
    )


m("Buyer / ERP", "Web (API)", 160, "1. POST /api/v1/orders, Idempotency-Key")
m("Web (API)", "MySQL", 190, "2. insert idempotency key (unique)")
m("Web (API)", "MySQL", 220, "3. BEGIN; lock customer; reserve stock; insert order + outbox; COMMIT")
m("Web (API)", "Valkey", 250, "4. dispatch RelayOutboxMessage")
m("Web (API)", "Buyer / ERP", 280, "5. 201 Created (stored for replay)", ret=True)
m("Buyer / ERP", "Web (API)", 320, "6. retry with same key")
m("Web (API)", "Buyer / ERP", 350, "7. same 201, Idempotent-Replayed: true", ret=True)
m("Valkey", "Worker", 400, "8. relay: lock, route, mark dispatched")
m("Worker", "MySQL", 430, "9. webhook_deliveries row (unique)")
m("Worker", "Customer endpoint", 460, "10. POST webhook-id, timestamp, v1 signature")
m("Customer endpoint", "Worker", 490, "11. 204", ret=True)
m("Worker", "MySQL", 520, "12. status delivered")
p.group("Failure path", 40, 560, 1460, 400, RED)
m("Buyer / ERP", "Web (API)", 600, "a. POST order, one SKU short", color=RED)
m("Web (API)", "MySQL", 630, "b. conditional UPDATE matches 0 rows: ROLLBACK", color=RED)
m("Web (API)", "Buyer / ERP", 660, "c. 409 problem+json, shortages per SKU (key freed)", ret=True, color=RED)
m("Valkey", "Worker", 710, "d. DeliverWebhook", color=RED)
m("Worker", "Customer endpoint", 740, "e. POST (connect 3 s, total 10 s)", color=RED)
m("Customer endpoint", "Worker", 770, "f. 503 or timeout", ret=True, color=RED)
m("Worker", "Valkey", 800, "g. retry: backoff 10 s to 3 h, equal jitter, 10 tries", color=RED)
p.text("h. 5 straight failures to one host open a circuit breaker for 120 s: jobs are released, the host is not called.<br>"
       "i. 4xx other than 408 / 429: stop at once, delivery dead.<br>"
       "j. after the last try the job is in failed_jobs (DLQ); admin replays it from Webhook deliveries; CloudWatch alarm on webhook.dead.<br>"
       "k. Redis down after commit: the outbox row stays undispatched; the scheduler sweep re-dispatches it within 10 s.",
       80, 830, 1300, 100, 11)
pages.append(p)

# ---------- 6. Use cases ----------
p = Page("use", "6 Use cases", 1400, 840)
p.title("Use cases", "Actors and what each can do. Roles via spatie/laravel-permission, checked in policies")
p.group("Wholesale Order System", 360, 90, 680, 700, OURS, dashed=False)
actors = {"Buyer": (120, 150), "ERP (API token)": (120, 420), "Sales": (1220, 120), "Warehouse": (1220, 300),
          "Accounts": (1220, 480), "Admin": (1220, 640), "Scheduler": (120, 650)}
aid = {k: p.person(k, x, y) for k, (x, y) in actors.items()}


def uc(text, x, y):
    return p.add("ellipse;html=1;whiteSpace=wrap;fillColor=#E7F5FF;strokeColor=#1971C2;fontSize=11;", text, x, y, 230, 46)


cases = [
    ("Browse catalog with tier prices", 400, 120, ["Buyer", "ERP (API token)"]),
    ("Place order (idempotent)", 400, 180, ["Buyer", "ERP (API token)"]),
    ("Track order, download invoice", 400, 240, ["Buyer", "ERP (API token)"]),
    ("Cancel before picking", 400, 300, ["Buyer"]),
    ("Create API tokens", 400, 360, ["Buyer"]),
    ("Receive signed webhooks", 400, 430, ["ERP (API token)"]),
    ("Cancel held orders after 48 h", 400, 660, ["Scheduler"]),
    ("Re-send missed outbox events", 400, 720, ["Scheduler"]),
    ("Approve orders over credit", 780, 110, ["Sales", "Admin"]),
    ("Manage customers, tiers, credit", 780, 170, ["Sales", "Admin"]),
    ("Manage products and prices", 780, 230, ["Sales", "Admin"]),
    ("Pick and ship (stock out, invoice)", 780, 300, ["Warehouse", "Admin"]),
    ("Receive and adjust stock", 780, 360, ["Warehouse", "Admin"]),
    ("Mark invoices paid", 780, 470, ["Accounts", "Admin"]),
    ("See sales, AR aging, low stock", 780, 530, ["Accounts", "Sales", "Admin"]),
    ("Replay dead webhooks", 780, 660, ["Admin"]),
]
for text, x, y, who in cases:
    u = uc(text, x, y)
    for a in who:
        p.line(aid[a], u)
pages.append(p)

# ---------- 7. Modules ----------
p = Page("mod", "7 Modules", 1600, 920)
p.title("Modules and classes (C4 level 4)",
        "Domain is plain PHP (no Laravel, checked by Pest arch tests). Application holds use cases. HTTP, Filament and jobs are adapters")


def cls(title, members, x, y, color, w=260):
    h = 30 + 16 * len(members)
    cid = p.add(f"swimlane;fontStyle=1;startSize=26;fillColor={FILL.get(color, '#fff')};strokeColor={color};html=1;fontSize=12;",
                title, x, y, w, h)
    p.add("text;html=1;align=left;verticalAlign=top;spacingLeft=6;fontSize=10;whiteSpace=wrap;", "<br>".join(members), 0, 26, w, h - 26, parent=cid)
    return cid


p.group("App\\Domain (pure)", 40, 90, 560, 560, DATA)
money = cls("Shared\\Money", ["+cents: int", "+plus() minus() times()", "+percentBps(bps) half up"], 60, 130, DATA, 240)
calc = cls("Pricing\\PriceCalculator", ["+price(list, qty, tierBps, breaks, taxBps): LinePrice", "rule: list | tier | volume:N"], 320, 130, DATA, 260)
alloc = cls("Inventory\\Allocator", ["+allocate(qty, Availability[], preferred): Allocation[]|null", "one warehouse beats a split"], 320, 260, DATA, 260)
status = cls("Ordering\\OrderStatus (enum)", ["pending_approval, confirmed, picking,", "shipped, completed, cancelled", "+canMoveTo() +holdsStock()"], 60, 260, DATA, 240)
credit = cls("Ordering\\CreditPolicy", ["+initialStatus(limit, exposure, total)"], 60, 400, DATA, 240)
signer = cls("Webhooks\\Signer", ["+sign(secret, id, ts, body)", "+verify(...) constant time"], 320, 400, DATA, 260)
backoff = cls("Shared\\Backoff", ["+seconds(attempt, base, cap)", "equal jitter"], 60, 510, DATA, 240)
inv = cls("Billing\\InvoiceNumber", ["+format(year, seq): INV-YYYY-NNNNNN", "+dueDate(issued, terms)"], 320, 510, DATA, 260)
p.group("App\\Application (use cases)", 640, 90, 520, 560, OURS)
place = cls("Ordering\\PlaceOrder", ["+handle(PlaceOrderData): Order", "tx: lock customer, price, reserve, outbox"], 660, 130, OURS, 240)
trans = cls("Ordering\\TransitionOrder", ["+approve() +startPicking() +ship()", "+cancel() +markPaid()", "optimistic lock on version"], 910, 130, OURS, 230)
stock = cls("Inventory\\StockService", ["+reserve() +release() +ship()", "+receive() +adjust()", "conditional UPDATE + ledger"], 660, 270, OURS, 240)
invs = cls("Billing\\InvoiceService", ["+issueFor(Order): Invoice", "gapless number per year"], 910, 290, OURS, 230)
outb = cls("Outbox\\Outbox / OutboxRouter", ["+record(type, aggregate, payload)", "+route(message): mail, PDF, webhooks"], 660, 410, OURS, 240)
rep = cls("Reports\\ReportService", ["+salesByDay() +topProducts()", "+lowStock() +receivablesAging()", "Cache::flexible + version"], 910, 540, OURS, 230)
cat = cls("Catalog\\CatalogService", ["+search(tier, q, category): CursorPaginator"], 660, 540, OURS, 240)
p.group("Adapters", 1200, 90, 360, 560, INFRA)
api = cls("Http\\Controllers\\Api\\V1", ["Catalog, Order, Invoice, Report", "Resources = DTOs", "Idempotency, ETag, RequestId"], 1220, 130, INFRA, 320)
portal = cls("Http\\Controllers\\Portal", ["Inertia pages (Vue + shadcn-vue)"], 1220, 270, INFRA, 320)
fil = cls("Filament\\Resources", ["Orders, Customers, Products, Stock,", "Invoices, Webhook deliveries, widgets"], 1220, 350, INFRA, 320)
jobs = cls("Jobs", ["RelayOutboxMessage, DeliverWebhook,", "GenerateInvoicePdf (ShouldBeUnique)"], 1220, 470, INFRA, 320)
models = cls("Models (Eloquent)", ["Order, OrderLine, StockLevel, Invoice, ..."], 1220, 580, INFRA, 320)
p.arrow(calc, money, "uses")
p.arrow(place, calc, "uses")
p.arrow(place, alloc, "uses", points=[(630, 190), (630, 300)])
p.arrow(place, stock, "")
p.arrow(trans, stock, "", points=[(1020, 240), (780, 240)])
p.arrow(trans, invs, "")
p.arrow(api, place, "calls", points=[(1190, 150), (1190, 112), (780, 112)])
p.arrow(fil, trans, "calls", points=[(1180, 375), (1180, 170)])
p.arrow(jobs, outb, "calls", points=[(1170, 495), (1170, 445)])
p.text("Use cases call the domain (PriceCalculator, Allocator, CreditPolicy, OrderStatus); jobs use Signer and Backoff. "
       "Adapters call use cases only. Nothing in Domain imports Laravel or Eloquent: a Pest arch test fails the build if it does.",
       640, 690, 900, 40, 11)
p.legend(40, 700)
pages.append(p)

# ---------- 8. ERD ----------
p = Page("erd", "8 ERD", 1660, 960)
p.title("Data model (MySQL 8.4)", "PK bold, FK italic. CHECK reserved <= on_hand and >= 0 on stock_levels")
tiers = p.table("price_tiers", ["<b>id</b>", "name (unique)", "discount_bps"], 40, 100)
wh = p.table("warehouses", ["<b>id</b>", "code (unique)", "name"], 40, 260)
prod = p.table("products", ["<b>id</b>", "sku (unique)", "name, category, unit", "list_price_cents", "tax_rate_bps", "active, deleted_at"], 320, 100)
vb = p.table("volume_breaks", ["<b>id</b>", "<i>product_id</i>, <i>price_tier_id</i>", "min_qty (unique per pair)", "unit_price_cents"], 40, 420)
sl = p.table("stock_levels", ["<b>id</b>", "<i>product_id</i>, <i>warehouse_id</i> (unique)", "on_hand, reserved", "reorder_point"], 320, 300)
sm = p.table("stock_movements (ledger)", ["<b>id</b>", "<i>product_id</i>, <i>warehouse_id</i>", "type: receipt|adjust|reserve|release|ship", "on_hand_delta, reserved_delta", "<i>order_id</i>, <i>user_id</i>, note"], 320, 470, w=270)
cust = p.table("customers", ["<b>id</b>", "name, vat_number, email", "<i>price_tier_id</i>", "<i>default_warehouse_id</i>", "credit_limit_cents", "payment_terms_days", "webhook_url, webhook_secret (encrypted)", "deleted_at"], 640, 100, w=260)
users = p.table("users", ["<b>id</b>", "<i>customer_id</i> (null = staff)", "name, email, password", "two_factor_*"], 640, 330, w=260)
orders = p.table("orders", ["<b>id</b>", "public_id (ULID, unique)", "<i>customer_id</i>, <i>placed_by_id</i>", "status, version", "subtotal, discount, tax, total (cents)", "po_number, notes", "placed_at, shipped_at, cancelled_at"], 960, 100, w=260)
lines = p.table("order_lines", ["<b>id</b>", "<i>order_id</i>, <i>product_id</i>", "sku, name (snapshot)", "qty, list_unit, unit, net, tax", "price_rule"], 960, 330, w=260)
allocs = p.table("order_allocations", ["<b>id</b>", "<i>order_line_id</i>", "<i>stock_level_id</i>", "qty"], 960, 490, w=260)
hist = p.table("order_status_history", ["<b>id</b>", "<i>order_id</i>", "from_status, to_status", "<i>user_id</i>, reason"], 960, 620, w=260)
inv = p.table("invoices", ["<b>id</b>", "number (unique)", "<i>order_id</i> (unique)", "<i>customer_id</i>", "status, total_cents", "issued_on, due_on, paid_at", "pdf_path"], 1280, 100, w=240)
seq = p.table("invoice_sequences", ["<b>year</b>", "last_number"], 1280, 330, w=240)
ob = p.table("outbox_messages", ["<b>id</b> (ULID)", "type, aggregate_type, aggregate_id", "payload (json)", "created_at, dispatched_at"], 1280, 420, w=240)
wd = p.table("webhook_deliveries", ["<b>id</b>", "<i>outbox_id</i>, <i>customer_id</i> (unique)", "event, status, attempts", "last_http_status, last_error"], 1280, 560, w=240)
ik = p.table("idempotency_keys", ["<b>id</b>", "<i>user_id</i>, key (unique)", "request_hash", "status, response"], 640, 560, w=260)
for a, b in [(vb, prod), (vb, tiers), (sl, prod), (sl, wh), (sm, sl), (cust, tiers), (users, cust), (orders, cust),
             (lines, orders), (allocs, lines), (allocs, sl), (hist, orders), (inv, orders), (wd, ob), (ik, users)]:
    p.add(f"edgeStyle=entityRelationEdgeStyle;html=1;endArrow=ERmandOne;startArrow=ERmany;strokeColor={GREY};", edge=True, src=a, tgt=b)
pages.append(p)

# ---------- 9. State machines ----------
p = Page("st", "9 State machines", 1500, 800)
p.title("State machines", "Order (top), enforced by OrderStatus::canMoveTo and a versioned UPDATE. Webhook delivery (bottom)")
s0 = p.dot(40, 215)
pa = p.state("Pending approval<br>(stock held)", 100, 200, EXT)
co = p.state("Confirmed<br>(stock held)", 330, 200)
pk = p.state("Picking<br>(stock held)", 560, 200)
sh = p.state("Shipped<br>stock out, invoice issued", 790, 200, DATA, w=180)
cp = p.state("Completed<br>invoice paid", 1050, 200, DATA)
cx = p.state("Cancelled<br>stock released", 450, 380, INFRA)
p.arrow(s0, pa, "")
p.text("over credit", 20, 245, 80, 20, 10)
p.arrow(s0, co, "within credit", points=[(50, 150), (405, 150)])
p.arrow(pa, co, "sales approves")
p.arrow(co, pk, "warehouse picks")
p.arrow(pk, sh, "warehouse ships")
p.arrow(sh, cp, "accounts: paid")
p.arrow(pa, cx, "48 h passed / cancel", color=RED, points=[(175, 405)])
p.arrow(co, cx, "buyer or sales cancels", color=RED)
p.arrow(pk, cx, "sales cancels", color=RED, points=[(635, 405)])
w0 = p.dot(40, 585)
pe = p.state("Pending", 100, 570)
de = p.state("Delivered", 360, 500, DATA)
fa = p.state("Failed<br>waiting retry", 360, 640, EXT)
dd = p.state("Dead<br>(failed_jobs)", 640, 640, RED)
br = p.state("Released<br>breaker open", 640, 500, INFRA)
p.arrow(w0, pe)
p.arrow(pe, de, "2xx", points=[(175, 525)])
p.arrow(pe, fa, "5xx / timeout", points=[(175, 665)])
p.arrow(fa, de, "2xx on retry")
p.arrow(fa, dd, "10th try / 4xx", color=RED)
p.arrow(fa, br, "5 fails on host", points=[(560, 640), (560, 525)])
p.arrow(br, fa, "after 120 s", dashed=True, points=[(715, 600), (480, 600)])
p.arrow(dd, pe, "admin replays", dashed=True, points=[(715, 740), (175, 740)])
p.legend(1150, 520)
pages.append(p)

OUT.parent.mkdir(parents=True, exist_ok=True)
OUT.write_text('<mxfile host="generate_diagrams.py">' + "".join(pg.xml() for pg in pages) + "</mxfile>\n", encoding="utf-8")
print(f"wrote {OUT} ({len(pages)} pages)")

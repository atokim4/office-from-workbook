"""Six practice workbooks of a made-up electrical firm, each with an answer key written by hand beside the rows.

Every row is given together with where it must end. All people, firms, numbers and addresses are invented; phone
numbers come from the ranges Ofcom keeps free for drama."""
import datetime as dt
import json
import pathlib
import sys

from xlsx import Book, Err, F, col

OUT = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else pathlib.Path(__file__).parent / "books")
D = dt.date
GBP = "£#,##0.00"


class Key:
    def __init__(self):
        self.rows, self.listed, self.money = [], [], {}

    def imported(self, sheet, row, **values):
        self.rows.append(dict(sheet=sheet, row=row, ends="imported", values=values))

    def merged(self, sheet, row, into):
        self.rows.append(dict(sheet=sheet, row=row, ends="merged", into=into))

    def asks(self, sheet, row, why):
        self.rows.append(dict(sheet=sheet, row=row, ends="needs_you", why=why))

    def list(self, kind, sheet, text, row=None):
        self.listed.append(dict(kind=kind, sheet=sheet, row=row, text=text))

    def total(self, sheet, field, pence):
        self.money[f"{sheet}|{field}"] = pence


def save(name, book, key):
    OUT.mkdir(parents=True, exist_ok=True)
    book.save(OUT / f"{name}.xlsx")
    (OUT / f"{name}.json").write_text(json.dumps(key.__dict__, indent=1, ensure_ascii=False) + "\n")


CUSTOMERS = [
    ("Brightwater Dental Ltd", "Orla Finch", "01632 960101", "desk@brightwater.example", "4 Quay Street, Wexcombe", "ZZ1 4AB"),
    ("Tessaly Court Management", "Ivo Marsh", "01632 960102", "ivo@tessaly.example", "Tessaly Court, Hill Road", "ZZ1 5CD"),
    ("Pennywhistle Nursery", "Ada Rook", "01632 960103", "office@pennywhistle.example", "18 Lark Lane", "ZZ2 1EF"),
    ("Mrs D Okonjo", None, "07700 900104", "d.okonjo@mail.example", "7 Fen View", "ZZ2 3GH"),
    ("Harbour & Vine Restaurant", "Leo Santos", "01632 960105", "leo@harbourvine.example", "The Old Slipway", "ZZ3 7JK"),
    ("Kestrel Self Storage", "Una Boyd", "01632 960106", "una@kestrel.example", "Unit 9, Ropewalk Estate", "ZZ3 8LM"),
    ("St Bride's Parish Hall", "Colm Reid", "01632 960107", "hall@stbrides.example", "Church Row", "ZZ4 2NP"),
    ("Aldous Ferreira", None, "07700 900108", "aldous@mail.example", "33 Mill Rise", "ZZ4 6QR"),
]
STAFF = [("Maeve Dunmore", "Owner", 4500), ("Tomasz Wilk", "Electrician", 2650), ("Priti Nair", "Electrician", 2700),
         ("Gareth Pugh", "Electrician", 2475), ("Sol Abara", "Apprentice", 1250), ("Fern Castle", "Office", 1600)]


def tidy():
    """1. A tidy workbook: almost everything must go in without a question."""
    b, k = Book(), Key()
    s = b.sheet("Customers")
    s.row(1, ["Customer", "Contact", "Phone", "Email", "Address", "Postcode"])
    for i, c in enumerate(CUSTOMERS, 2):
        s.row(i, c)
        k.imported("Customers", i, name=c[0], contact=c[1], phone=c[2].replace(" ", ""), email=c[3], address=c[4], postcode=c[5])
    s = b.sheet("Staff")
    s.row(1, ["Name", "Role", "Hourly rate"])
    for i, (n, r, p) in enumerate(STAFF, 2):
        s.row(i, [n, r, p / 100], [None, None, GBP])
        k.imported("Staff", i, name=n, role=r, rate=p)
    k.total("Staff", "rate", sum(p for *_, p in STAFF))
    s = b.sheet("Jobs")
    s.row(1, ["Job No.", "Customer", "Description", "Start", "Finish", "Status", "Engineer", "Price ex VAT"])
    words = [("Booked", "booked"), ("In progress", "in progress"), ("Completed", "done"), ("Invoiced", "invoiced")]
    work = ["Consumer unit change", "Emergency lighting test", "EV charger", "Rewire of first floor", "Fault finding, tripping RCD"]
    total = 0
    for i in range(30):
        r, c, w = i + 2, CUSTOMERS[i % 8][0], words[i % 4]
        start, end, price = D(2026, 1, 5) + dt.timedelta(days=9 * i), D(2026, 1, 7) + dt.timedelta(days=9 * i), 18000 + 3725 * i
        s.row(r, [2001 + i, c, work[i % 5], start, end, w[0], STAFF[1 + i % 3][0], price / 100], [None] * 7 + [GBP])
        k.imported("Jobs", r, number=str(2001 + i), customer=c, title=work[i % 5], starts_on=str(start), ends_on=str(end), status=w[1], worker=STAFF[1 + i % 3][0], price=price, price_basis="net")
        total += price
    s.row(33, ["Total"] + [None] * 6 + [F("=SUM(H2:H31)", total / 100)], [None] * 7 + [GBP])
    k.list("totals row", "Jobs", "Total", 33)
    k.total("Jobs", "price", total)
    s = b.sheet("Hours")
    s.row(1, ["Date", "Staff", "Job", "Hours", "Notes"])
    for i in range(60):
        r, day, who, h = i + 2, D(2026, 2, 2) + dt.timedelta(days=i), STAFF[1 + i % 4][0], [7.5, 8, 4.25, 7.33][i % 4]
        s.row(r, [day, who, 2001 + i % 30, h, "Late finish" if i % 9 == 0 else None])
        k.imported("Hours", r, worked_on=str(day), worker=who, job=str(2001 + i % 30), seconds=round(h * 3600), notes="Late finish" if i % 9 == 0 else None)
    s = b.sheet("Invoices")
    s.row(1, ["Invoice No", "Date", "Customer", "Job No", "Net", "VAT", "Total inc VAT", "Status"])
    sums = [0, 0, 0]
    for i in range(20):
        r, c, day = i + 2, CUSTOMERS[i % 8][0], D(2026, 3, 1) + dt.timedelta(days=6 * i)
        net = 18003 + 3725 * i
        vat = (net * 20 + 50) // 100
        sums = [sums[0] + net, sums[1] + vat, sums[2] + net + vat]
        paid = i % 3 == 0
        s.row(r, [f"INV-{501 + i}", day, c, 2001 + i, net / 100, F(f"=ROUND(E{r}*0.2,2)", vat / 100), F(f"=E{r}+F{r}", (net + vat) / 100), "Paid" if paid else "Sent"], [None] * 4 + [GBP] * 3)
        k.imported("Invoices", r, number=f"INV-{501 + i}", issued_on=str(day), customer=c, job=str(2001 + i), net=net, vat=vat, gross=net + vat, status="paid" if paid else "sent")
    for f, p in zip(("net", "vat", "gross"), sums):
        k.total("Invoices", f, p)
    save("1-tidy", b, k)


def names():
    """2. The same customer written several ways, and different customers who look alike."""
    b, k = Book(), Key()
    s = b.sheet("Client list")
    s.row(1, ["Client Name", "Tel", "Mobile", "E-mail", "Address", "Post Code"])
    rows = [
        (["Brightwater Dental Ltd", "01632 960101", None, None, "4 Quay Street", "ZZ1 4AB"], ("new", dict(name="Brightwater Dental Ltd", phone="01632960101", email="desk@brightwater.example"))),
        (["BRIGHTWATER DENTAL LIMITED", "01632 960 101", None, "desk@brightwater.example", None, None], ("merge", 2)),
        (["Brightwater Dental", "+44 1632 960101", None, None, None, "ZZ1 4AB"], ("merge", 2)),
        (["J Smith", "01632 960111", None, None, "2 Elm Close", "ZZ5 1AA"], ("new", dict(name="J Smith", phone="01632960111"))),
        (["J. Smith", "01632 960112", None, None, "90 High Street", "ZZ6 2BB"], ("ask", "the same name")),
        (["Flat 1 Meadow Court", "01632 960113", None, None, "Meadow Court", "ZZ5 1AB"], ("new", dict(name="Flat 1 Meadow Court"))),
        (["Flat 2 Meadow Court", "01632 960114", None, None, "Meadow Court", "ZZ5 1AB"], ("new", dict(name="Flat 2 Meadow Court"))),
        (["Oak Lodge", "01632 960115", None, None, "1 Park Way", "ZZ7 3CC"], ("new", dict(name="Oak Lodge"))),
        (["Oak Lodge Care Home", "01632 960116", None, None, "55 Dock Road", "ZZ8 4DD"], ("new", dict(name="Oak Lodge Care Home"))),
        (["Vantage Lettings", None, "07700 900117", "hello@vantage.example", None, None], ("new", dict(name="Vantage Lettings", mobile="07700900117"))),
        (["Vantage Letings", None, None, None, "Station Parade", None], ("ask", "close to")),
        (["Rosalind Tate", None, "07700 900117", None, None, None], ("ask", "the same phone")),
        (["Pennywhistle Nursery", "01632 960103", None, None, "18 Lark Lane", "ZZ2 1EF"], ("new", dict(name="Pennywhistle Nursery"))),
        (["Pennywhistle Nursery", "01632 960103", None, None, "18 Lark Lane", "ZZ2 9XX"], ("ask", "the same name")),
        (["Harris", "01632 960118", None, None, None, None], ("new", dict(name="Harris"))),
        (["Harris Ltd", "01632 960119", None, None, None, None], ("ask", "close to")),
        (["Mallow Press", "01632 960120", None, None, None, None], ("new", dict(name="Mallow Press"))),
        (["Mallow Press", None, None, None, "3 Ferry Walk", None], ("ask", "the same name")),
    ]
    for r, (cells, (what, x)) in enumerate(rows, 2):
        s.row(r, cells)
        {"new": lambda: k.imported("Client list", r, **x), "merge": lambda: k.merged("Client list", r, f"Client list row {x}"), "ask": lambda: k.asks("Client list", r, x)}[what]()
    s = b.sheet("Job sheet")
    s.row(1, ["Job Ref", "Client", "Work", "Status"])
    jobs = [("brightwater dental ltd.", "Brightwater Dental Ltd"), ("Brightwater Dental", "Brightwater Dental Ltd"), ("Oak Lodge", "Oak Lodge"), ("Flat 2, Meadow Court", "Flat 2 Meadow Court"),
            ("Brightwater Dentel", None, "could be"), ("J Smith", None, "could be"), ("Pennywhistle Nursery", None, "could be"), ("Marlowe Joinery", "Marlowe Joinery"), ("marlowe joinery", "Marlowe Joinery"),
            ("Harris", "Harris"), ("Harris Ltd", None, "waits for")]
    for r, j in enumerate(jobs, 2):
        s.row(r, [f"J{r + 98}", j[0], "Small works", "Booked"])
        if j[1]:
            k.imported("Job sheet", r, number=f"J{r + 98}", customer=j[1])
        else:
            k.asks("Job sheet", r, j[2])
    k.list("new customer made from a name on another row", "", "Marlowe Joinery")
    save("2-names", b, k)


def dates():
    """3. Every way of writing a date, on the 1904 calendar, with a column that Excel has turned round."""
    b, k = Book(date1904=True), Key()
    s = b.sheet("Quotes")
    s.row(1, ["Quote No", "Customer", "Quote date", "Net"])
    y = [("25/04/2026", "2026-04-25"), ("04/25/2026", "2026-04-25"), ("04/04/2026", "2026-04-04"), ("03/04/2026", None, "can be"), ("3 Apr 2026", "2026-04-03"), ("3rd April 26", "2026-04-03"),
         ("Friday 3 April 2026", "2026-04-03"), ("April 3, 2026", "2026-04-03"), ("2026-04-03", "2026-04-03"), (D(2026, 4, 3), "2026-04-03"), (b.serial(D(2026, 4, 16)), "2026-04-16"), (20260403, "2026-04-03"),
         ("25.4.26", None, "can be"), ("31/02/2026", None, "not a possible"), ("3 April", None, "can't be read"), ("next week", None, "can't be read"), (D(1996, 4, 3), None, "not a likely"),
         (dt.datetime(2026, 5, 20, 9, 30), "2026-05-20"), ("29/02/2028", "2028-02-29"), ("14-Jun-26", "2026-06-14")]
    for r, d in enumerate(y, 2):
        s.row(r, [f"Q{r}", "Kestrel Self Storage", d[0], 100], [None, None, None, GBP])
        if d[1]:
            k.imported("Quotes", r, number=f"Q{r}", customer="Kestrel Self Storage", quoted_on=d[1], net=10000)
        else:
            k.asks("Quotes", r, d[2])
    k.total("Quotes", "net", 10000 * len(y))
    s = b.sheet("Visits")
    s.row(1, ["Job No", "Client", "Start date", "Date completed (dd/mm/yy)"])
    turned = [D(2026, 3, 4), D(2026, 5, 6), D(2026, 7, 7), D(2026, 2, 1), D(2026, 9, 8), "17/04/2026", "28/05/2026"]
    for r, d in enumerate(turned, 2):
        s.row(r, [r, "Kestrel Self Storage", d, "05/06/26"])
        if isinstance(d, str) or d.day == d.month:
            k.imported("Visits", r, number=str(r), starts_on=f"{d[6:]}-{d[3:5]}-{d[:2]}" if isinstance(d, str) else str(d), ends_on="2026-06-05")
        else:
            k.asks("Visits", r, "swapped")
    save("3-dates", b, k)


def money():
    """4. Amounts as text, other currencies, and formulas that can't be trusted."""
    b, k = Book(), Key()
    s = b.sheet("Sales")
    s.row(1, ["Inv No", "Customer", "Net", "VAT", "Gross", "Paid"])
    R = lambda i: i + 2
    rows = [
        (["GBP 1,200.50", None, None, "Yes"], [], (120050, None, None, "paid")), (["£85", None, None, "No"], [], (8500, None, None, "unpaid")),
        ([1200.5, 240.1, 1440.6, D(2026, 5, 1)], [GBP] * 3, (120050, 24010, 144060, "2026-05-01")), (["1.200,50"], [], "can't be read"), (["1,20"], [], "can't be read"),
        (["£120 + VAT"], [], "can't be read"), (["TBC"], [], "can't be read"), ([-45], [GBP], "negative"), (["(45.00)"], [], "can't be read"), ([300], ["[$$-409]#,##0.00"], "another currency"),
        ([300], ["#,##0.00 [$€-407]"], "another currency"), (["€300"], [], "can't be read"), ([0.2], ["0%"], "percentage"),
        ([10.03, F("=C15*0.2", 2.006), F("=C15+D15", 12.036)], [GBP] * 3, (1003, 201, 1204, None)), ([33.333333], [], "parts of a penny"),
        ([500, 100, 610], [GBP] * 3, "make 600.00, not 610.00"), ([F("=100+50", 140)], [GBP], "but the formula gives"), ([F("=Prices!B2", Err("#REF!"))], [GBP], "shows an error"),
        ([F("=[1]Rates!$A$1*2", 90)], [GBP], "another workbook"), ([F("=300+25.5")], [GBP], (32550, None, None, None)), ([0.1 + 0.2], [], (30, None, None, None)),
        ([F("=TODAY()-46000", 382)], [], "every time"), ([100, 20, 120, 95], [GBP] * 4, "an amount or a date"), ([Err("#N/A")], [], "shows an error"),
    ]
    for i, (cells, fmts, x) in enumerate(rows):
        r = R(i)
        s.row(r, [f"S-{r}", "Aldous Ferreira", *cells], [None, None, *fmts])
        if isinstance(x, str):
            k.asks("Sales", r, x)
        else:
            v = dict(number=f"S-{r}", net=x[0], vat=x[1], gross=x[2])
            if x[3]:
                v["paid_on" if x[3][0] == "2" else "status"] = x[3]
            k.imported("Sales", r, **v)
    # readable amounts, also those on rows that ask about something else: 14.00 is the stale 140, not 150
    k.total("Sales", "net", 120050 + 8500 + 120050 + 1003 + 50000 + 14000 + 9000 + 32550 + 30 + 38200 + 10000)
    k.total("Sales", "vat", 24010 + 201 + 10000 + 2000)
    k.total("Sales", "gross", 144060 + 1204 + 61000 + 12000)
    s = b.sheet("Bills")
    s.row(1, ["Invoice", "Client", "Amount"])
    s.row(2, ["B-1", "Aldous Ferreira", 50])
    k.asks("Bills", 2, "whether VAT is inside")
    k.total("Bills", "amount", 5000)
    s = b.sheet("Work")
    s.row(1, ["Job", "Customer", "Work", "Price"])
    for r, p in ((2, 900), (3, None), (4, "£1,250")):
        s.row(r, [r, "Aldous Ferreira", "Lights", p])
    s.merges.append("D2:D3")
    k.asks("Work", 2, "merged over several rows")
    k.asks("Work", 3, "merged over several rows")
    k.imported("Work", 4, number="4", price=125000, price_basis="unstated")
    k.total("Work", "price", 90000 + 125000)
    save("4-money", b, k)


def layout():
    """5. Tables that share a sheet, merged headings, hidden things, notes and comments."""
    b, k = Book(), Key()
    s = b.sheet("Office")
    s.row(1, ["Larkmoor Electrical, office book"])
    s.merges.append("A1:F1")
    k.list("text outside the tables", "Office", "Larkmoor Electrical, office book", 1)
    s.row(3, ["Customer", "Contact details", None, "Gate code"])
    s.merges += ["A3:A4", "B3:C3", "D3:D4"]
    s.row(4, [None, "Phone", "Email"])
    k.list("column the app does not know", "Office", "Gate code")
    s.row(5, ["Brightwater Dental Ltd", "01632 960101", "desk@brightwater.example", "4471#"])
    s.comments["A5"] = "Always ask for Orla"
    s.row(6, ["Kestrel Self Storage", "01632 960106", None, None])
    s.row(7, ["Prices to be agreed by Maeve"])
    k.imported("Office", 5, name="Brightwater Dental Ltd", phone="01632960101", email="desk@brightwater.example", extra={"Gate code": "4471#"})
    k.imported("Office", 6, name="Kestrel Self Storage", phone="01632960106")
    k.asks("Office", 7, "only a name")
    k.list("comment", "Office", "Always ask for Orla", 5)
    s.row(9, ["Job No", "Customer", "Description", "Status", None, "Staff", "Rate"])
    s.row(10, ["A1", "Kestrel Self Storage", "Lights", "Done", None, "Tomasz Wilk", 26.5])
    s.row(11, ["A2", None, "Sockets", "Booked", None, "Priti Nair", 27])
    s.merges.append("B10:B11")
    s.row(13, ["A3", "Brightwater Dental Ltd", "Alarm", "Booked"])
    s.row(14, ["* A2 may move to June"])
    s.put(15, 9, "ring Una back")
    k.imported("Office", 10, number="A1", customer="Kestrel Self Storage", title="Lights", status="done", table="jobs")
    k.imported("Office", 10, name="Tomasz Wilk", rate=2650, table="staff")
    k.imported("Office", 11, number="A2", customer="Kestrel Self Storage", title="Sockets", status="booked", table="jobs")
    k.imported("Office", 11, name="Priti Nair", rate=2700, table="staff")
    k.imported("Office", 13, number="A3", customer="Brightwater Dental Ltd")
    k.list("note", "Office", "* A2 may move to June", 14)
    k.list("cell outside the table", "Office", "ring Una back", 15)
    k.total("Office", "rate", 5350)
    s.box = "Van MOT due in March"
    k.list("text box", "", "Van MOT due in March")
    s = b.sheet("Timesheet")
    s.row(1, ["Worker", "Day", "Hrs", "Job"])
    good = [("Tomasz Wilk", D(2026, 5, 18), 7.5, 27000), ("Priti Nair", D(2026, 5, 18), "7h30", 27000), ("Priti Nair", D(2026, 5, 19), "7:15", 26100), ("Tomasz Wilk", D(2026, 5, 19), "8 hrs", 28800)]
    for r, (w, d, h, sec) in enumerate(good, 2):
        s.row(r, [w, d, h, "A1"])
        k.imported("Timesheet", r, worker=w, worked_on=str(d), seconds=sec, job="A1")
    s.put(6, 1, "Priti Nair"), s.put(6, 2, D(2026, 5, 20)), s.put(6, 3, 0.3125, "h:mm")
    k.imported("Timesheet", 6, worker="Priti Nair", seconds=27000, job=None)
    s.row(7, ["Priti Nair", D(2026, 5, 21), 8, "A1"], strike=True)
    k.asks("Timesheet", 7, "crossed out")
    s.row(8, ["Tomasz Wilk", D(2026, 5, 21), 8, "A1"])
    s.hidden_rows.add(8)
    k.asks("Timesheet", 8, "row is hidden")
    s.row(9, ["Tomasz Wilk", D(2026, 5, 22), 75, "A1"])
    k.asks("Timesheet", 9, "not a likely working time")
    s.row(10, ["Total hours", None, 121])
    k.list("totals row", "Timesheet", "Total hours", 10)
    s = b.sheet("Old quotes", hidden=True)
    s.row(1, ["Quote", "Client", "Net"])
    s.row(2, ["7", "Kestrel Self Storage", 80])
    k.asks("Old quotes", 2, "is hidden")
    k.total("Old quotes", "net", 8000)
    s = b.sheet("Van stock")
    s.row(1, ["Item", "Qty"])
    s.row(2, ["Cable clips", 400])
    k.list("sheet without a table the app knows", "Van stock", "Cable clips | 400", 2)
    save("5-layout", b, k)


def repeats():
    """6. Repeated numbers, repeated hours, references that lead nowhere, phones without their 0."""
    b, k = Book(), Key()
    s = b.sheet("Contacts")
    s.row(1, ["Company", "Telephone No", "Notes"])
    s.row(2, ["Harbour & Vine Restaurant", 1632960105, "Closed Mondays"])
    s.row(3, ["St Bride's Parish Hall", 441632960107])
    s.row(4, ["Aldous Ferreira", "07700 900108 / 01632 960108"])
    s.row(5, ["Saint Brides Parish Hall", "01632 960107"])
    k.imported("Contacts", 2, name="Harbour & Vine Restaurant", phone="01632960105", notes="Closed Mondays")
    k.asks("Contacts", 3, "not one complete phone number")
    k.asks("Contacts", 4, "not one complete phone number")
    k.asks("Contacts", 5, "the same name")
    s = b.sheet("Jobs")
    s.row(1, ["#", "Job #", "Customer", "Details", "Status"])
    rows = [("0042", "Harbour and Vine Restaurant", "Kitchen lights", "Done"), ("43", "Harbour & Vine Restaurant", "Cellar", "Booked"), ("43", "Harbour & Vine Restaurant", "Cellar", "Booked"),
            ("44", "Harbour & Vine Restaurant", "Sign", "Booked"), ("44", "Harbour & Vine Restaurant", "Sign", "Done"), ("45", "Aldous Ferreira", "Shower", "Booked"), ("46", "Harbour & Vine Restaurant", "Bar", "Awaiting parts"),
            (None, "Harbour & Vine Restaurant", "Terrace", "Booked")]
    for r, (n, c, d, st) in enumerate(rows, 2):
        s.row(r, [r - 1, int(n) if n else None, c, d, st], [None, "0000" if n == "0042" else None])
    k.imported("Jobs", 2, number="0042", customer="Harbour & Vine Restaurant", extra={"#": "1"})
    k.imported("Jobs", 3, number="43", status="booked")
    k.merged("Jobs", 4, "Jobs row 3")
    k.asks("Jobs", 5, "44 is also on")
    k.asks("Jobs", 6, "44 is also on")
    k.asks("Jobs", 7, "waits for the customer")
    k.asks("Jobs", 8, "not one the app knows")
    k.asks("Jobs", 9, "is empty")
    s = b.sheet("Hours")
    s.row(1, ["Date worked", "Employee", "Hours worked", "Job No"])
    day = D(2026, 6, 22)
    hours = [("Gareth Pugh", 4, 43), ("Gareth Pugh", 4, 43), ("Gareth Pugh", 4, 42), ("Gareth Pugh", 3, 99), ("Gareth Pugh", 2, 44), ("Gareth Pugh", 2, None), ("G Pugh", 5, 43)]
    for r, (w, h, j) in enumerate(hours, 2):
        s.row(r, [day, w, h, j])
    k.imported("Hours", 2, worker="Gareth Pugh", seconds=14400, job="43")
    k.asks("Hours", 3, "second visit")
    k.asks("Hours", 4, "there is no job 42, only 0042")
    k.asks("Hours", 5, "there is no job 99")
    k.asks("Hours", 6, "waits for job 44")
    k.imported("Hours", 7, worker="Gareth Pugh", seconds=7200, job=None)
    k.asks("Hours", 8, "could be Gareth Pugh")
    save("6-repeats", b, k)


for make in (tidy, names, dates, money, layout, repeats):
    make()
print("6 workbooks in", OUT)

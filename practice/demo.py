"""The workbook the demo starts with: a small electrical firm's file with the mess such files have. All made up.

    python3 demo.py out.xlsx [day it is "today" in the demo, 2026-12-28]"""
import datetime as dt
import sys

from xlsx import Book, Err, F

TODAY = dt.date.fromisoformat(sys.argv[2]) if len(sys.argv) > 2 else dt.date(2026, 12, 28)
GBP = "£#,##0.00"


def day(n):
    return TODAY + dt.timedelta(days=n)


b = Book()
s = b.sheet("Customers")
s.row(1, ["Customer", "Contact", "Phone", "Email", "Address", "Postcode", "How they found us"])
CUSTOMERS = [
    ("Brightwater Dental Ltd", "Orla Finch", "01632 960101", "desk@brightwater.example", "4 Quay Street, Wexcombe", "ZZ1 4AB", "Google"),
    ("Tessaly Court Management", "Ivo Marsh", 1632960102, "ivo@tessaly.example", "Tessaly Court, Hill Road", "ZZ1 5CD", None),
    ("Pennywhistle Nursery", "Ada Rook", "01632 960103", "office@pennywhistle.example", "18 Lark Lane", "ZZ2 1EF", "Word of mouth"),
    ("Mrs D Okonjo", None, "07700 900104", "d.okonjo@mail.example", "7 Fen View", "ZZ2 3GH", None),
    ("Harbour & Vine Restaurant", "Leo Santos", 1632960105, "leo@harbourvine.example", "The Old Slipway", "ZZ3 7JK", "Van"),
    ("Kestrel Self Storage", "Una Boyd", "01632 960106", "una@kestrel.example", "Unit 9, Ropewalk Estate", "ZZ3 8LM", None),
    ("St Bride's Parish Hall", "Colm Reid", "01632 960107", "hall@stbrides.example", "Church Row", "ZZ4 2NP", None),
    ("Aldous Ferreira", None, "07700 900108", "aldous@mail.example", "33 Mill Rise", "ZZ4 6QR", "Google"),
    ("BRIGHTWATER DENTAL LIMITED", None, "01632 960 101", None, None, "ZZ1 4AB", None),
    ("Marlowe Joinery", "Tess Marlowe", "01632 960109", "tess@marlowe.example", "The Sawmill, Dock Road", "ZZ5 1TU", None),
    ("J Smith", None, "01632 960111", None, "2 Elm Close", "ZZ5 1AA", None),
    ("J. Smith", None, "01632 960112", None, "90 High Street", "ZZ6 2BB", None),
]
for i, c in enumerate(CUSTOMERS, 2):
    s.row(i, c)
s.comments["A4"] = "Fern: ring before 3 pm, the office closes early"

s = b.sheet("Team")
s.row(1, ["Name", "Role", "Mobile", "Hourly rate"])
TEAM = [("Maeve Dunmore", "Owner", "07700 900121", 45), ("Tomasz Wilk", "Electrician", "07700 900122", 26.5), ("Priti Nair", "Electrician", "07700 900123", 27),
        ("Gareth Pugh", "Electrician", "07700 900124", 24.75), ("Sol Abara", "Apprentice", "07700 900125", 12.5), ("Fern Castle", "Office", "07700 900126", 16)]
for i, t in enumerate(TEAM, 2):
    s.row(i, t, [None, None, None, GBP])

WORK = ["Consumer unit change", "Emergency lighting test", "EV charger, 7 kW", "Rewire of first floor", "Fault finding, tripping RCD", "Kitchen circuits and extractor", "Outdoor sockets", "Fire alarm service", "LED panels in the hall"]
s = b.sheet("Jobs")
s.row(1, ["Larkmoor Electrical: job book"])
s.merges.append("A1:I1")
s.row(2, ["Job No.", "Customer", "Description", "Site address", "Start", "Finish", "Status", "Engineer", "Price ex VAT"])
names = ["Brightwater Dental", "Tessaly Court Management", "Pennywhistle Nursery", "Mrs D Okonjo", "Harbour and Vine Restaurant", "Kestrel Self Storage", "St Brides Parish Hall", "Aldous Ferreira", "Marlowe Joinery"]
JOBS, r = [], 3
for i in range(36):
    who = TEAM[1 + i % 3][0]
    start = day(-150 + 5 * i) if i < 27 else day((-2, 0, 0, 0, 2, 3, 7, 9, 14)[i - 27])
    end = start + dt.timedelta(days=(0, 1, 3)[i % 3])
    status = ("Invoiced" if i < 20 else "Completed" if i < 27 else "In progress" if i < 30 else "Booked")
    price = 180 + 37.25 * (i * 7 % 23)
    cells = [1101 + i, names[i % 9], WORK[i * 4 % 9], "Rear entrance, ring the bell" if i % 4 == 1 else None, start, end if status != "Booked" else None, status, who, price]
    JOBS.append(cells)
    if i == 12:
        cells[8] = "£640.50"
    if i == 17:
        cells[8] = "TBC"
    if i == 22:
        cells[1] = "Kestral Self Storage"
    if i == 31:
        cells[6] = "Waiting on parts"
    if i == 25:
        cells[1] = "J Smith"
    s.row(r, cells, [None] * 8 + [GBP])
    r += 1
total = sum(j[8] for j in JOBS if not isinstance(j[8], str))
s.row(r, ["Total"] + [None] * 7 + [F(f"=SUM(I3:I{r - 1})", total)], [None] * 8 + [GBP])
s.row(r + 2, ["NB: Tomasz has the keys for Tessaly Court"])

s = b.sheet("Quotes")
s.row(1, ["Quote No", "Date", "Customer", "Description", "Net", "VAT", "Gross", "Status"])
QUOTES = [("Q-88", -24, "Kestrel Self Storage", "Security lighting, units 1 to 14", 1840, "Sent"), ("Q-89", -19, "Mrs D Okonjo", "Garden room supply", 965.5, "Accepted"), ("Q-90", -11, "Tessaly Court Management", "Stairwell lights, three blocks", 4120, "Sent"),
          ("Q-91", -9, "Harbour & Vine Restaurant", "Terrace heaters, own circuit", 712.35, "Lost"), ("Q-92", -4, "St Bride's Parish Hall", "Stage dimmer replacement", 1288, "Draft")]
for i, (no, n, c, d, net, st) in enumerate(QUOTES, 2):
    vat = round(net * 20) / 100
    s.row(i, [no, day(n), c, d, net, F(f"=ROUND(E{i}*0.2,2)", vat), F(f"=E{i}+F{i}", round(net + vat, 2)), st], [None] * 4 + [GBP] * 3)

s = b.sheet("Timesheet")
s.row(1, ["Date", "Name", "Job", "Hours", "Comments"])
r = 2
for i in range(64):
    d = day(-1 - i // 3)
    if d.weekday() > 4:
        continue
    who = 1 + i % 3
    job = next(j for j in reversed(JOBS[:30]) if j[7] == TEAM[who][0] and j[4] <= d)
    s.row(r, [d if i % 11 else d.strftime("%d %b %Y"), TEAM[who][0], job[0], [7.5, 8, "6h30", 4.25][i % 4], "Parts run to the wholesaler" if i % 13 == 5 else None])
    r += 1
s.row(r, [day(-5), "Gareth Pugh", 1190, 3])
s.row(r + 1, [day(-6), "Sol Abara", None, 7.5, "College day"])
s.row(r + 3, ["Total hours", None, None, F(f"=SUM(D2:D{r + 1})", 0)])

s = b.sheet("Invoices")
s.row(1, ["Invoice No", "Date", "Due", "Customer", "Job No", "Net", "VAT", "Total inc VAT", "Status", "Paid on"])
for i in range(20):
    r, j = i + 2, JOBS[i]
    net = 640.5 if i == 12 else 822.75 if i == 17 else j[8]
    vat = round(net * 20 + 1e-9) / 100
    sent = j[5] + dt.timedelta(days=2)
    paid = i not in (9, 14, 18, 19)
    when = sent + dt.timedelta(days=21)
    cells = [f"INV-{640 + i}", sent, sent + dt.timedelta(days=30), names[i % 9], j[0], net, F(f"=ROUND(F{r}*0.2,2)", vat), F(f"=F{r}+G{r}", round(net + vat, 2)), "Paid" if paid else "Sent", when if paid else None]
    if i == 6:
        cells[7] = F(f"=F{r}+G{r}", round(net + vat - 10, 2))
    if i == 11:
        cells[9] = "03/04/2026"
    if i == 16:
        cells[6], cells[7] = F(f"=F{r}*VATrate", Err("#NAME?")), F(f"=F{r}+G{r}", Err("#NAME?"))
    s.row(r, cells, [None] * 5 + [GBP] * 3)
s = b.sheet("Van stock")
s.row(1, ["Item", "Tomasz's van", "Priti's van"])
s.row(2, ["20 mm clips, box", 4, 2])
s.row(3, ["32 A RCBO", 6, 3])
b.save(sys.argv[1])

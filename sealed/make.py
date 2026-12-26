import json, datetime as dt
from xlsx import Book, F, Err, col
def D(s):
    y, m, d = map(int, s.split("-")); return dt.date(y, m, d)
ST = {"jobs": {"booked": "booked", "scheduled": "booked", "in progress": "in progress", "started": "in progress", "ongoing": "in progress", "done": "done", "complete": "done", "completed": "done", "finished": "done", "invoiced": "invoiced", "cancelled": "cancelled"},
      "quotes": {"draft": "draft", "sent": "sent", "accepted": "accepted", "won": "accepted", "declined": "declined", "lost": "declined", "rejected": "declined"},
      "invoices": {"unpaid": "unpaid", "outstanding": "unpaid", "overdue": "unpaid", "no": "unpaid", "paid": "paid", "yes": "paid", "void": "void"}}
MONEY, DATES = {"rate", "price", "net", "vat", "gross"}, {"starts_on", "ends_on", "quoted_on", "issued_on", "due_on", "paid_on", "worked_on"}
class K:
    def __init__(self, name, **kw): self.b, self.name, self.rows, self.listed = Book(**kw), name, [], []
    def sheet(self, *a, **kw): return self.b.sheet(*a, **kw)
    def note(self, sh, r, c, text): sh.put(r, c, text); self.li(sh, text)
    def li(self, sh, text): self.listed.append({"sheet": sh.name, "text": text})
    def comment(self, sh, at, text): sh.comments[at] = text; self.li(sh, text)
    def save(self):
        self.b.save(f"out/{self.name}.xlsx")
        json.dump({"rows": self.rows, "listed": self.listed}, open(f"out/{self.name}.json", "w"), indent=1, ensure_ascii=False)
class T:
    """A table. Ordinary cells give their own key; every odd cell needs its key written by hand as field=value."""
    def __init__(s, k, sh, kind, r, spec, start=1, fmts=None):
        s.k, s.sh, s.kind, s.at, s.start, s.f, s.fm = k, sh, kind, r + 1, start, [], []
        for i, x in enumerate(spec.split("|")):
            h, f = x.split(">"); sh.put(r, start + i, h.replace("\\n", "\n")); s.f.append(f)
            if f == "?": k.li(sh, h.split("\\n")[0])
            s.fm.append((fmts or {}).get(f, "#,##0.00" if f in MONEY else None))
    def auto(s, f, v):
        if isinstance(v, F): v = v.stored
        if f in MONEY:
            assert isinstance(v, (int, float)) and abs(v * 100 - round(v * 100)) < 1e-6, (f, v); return round(v * 100)
        if f in DATES: assert isinstance(v, dt.date), (f, v); return v.isoformat()
        if f == "seconds": assert isinstance(v, (int, float)) and v >= .25, v; return round(v * 3600)
        if f == "status": return ST[s.kind][v.lower()]
        if f in ("phone", "mobile"):
            d = "".join(c for c in v if c.isdigit()); assert len(d) == 11 and d[0] == "0", v; return d
        return str(v)
    def _put(s, cells, ends, over, clean=False, into=None):
        strike, hide, fm = over.pop("strike", False), over.pop("hide", False), over.pop("fm", {})
        assert len(cells) <= len(s.f), cells
        r = s.at; s.at += 1
        for i, v in enumerate(cells):
            if v is not None: s.sh.put(r, s.start + i, v, fm.get(s.f[i], s.fm[i] if not isinstance(v, str) else None), strike)
        if hide: s.sh.hidden_rows.add(r)
        e = {"sheet": s.sh.name, "row": r, "table": s.kind, "ends": ends, "clean": clean}
        if into: e["into"] = f"{s.sh.name} row {into}"
        if ends == "imported":
            e["values"] = {f: s.auto(f, v) for f, v in zip(s.f, cells) if v is not None and f != "?" and f not in over}
            e["values"].update({f: v for f, v in over.items() if v is not None})
        s.k.rows.append(e); return r
    def y(s, *c, **o): return s._put(c, "imported", o, True)
    def q(s, *c, **o): return s._put(c, "imported", o)
    def n(s, *c, **o): return s._put(c, "needs_you", o)
    def m(s, into, *c, **o): return s._put(c, "merged", o, into=into)
    def tot(s, *c):
        for i, v in enumerate(c):
            if v is not None: s.sh.put(s.at, s.start + i, v, s.fm[i] if not isinstance(v, str) else None)
        s.k.li(s.sh, next(v for v in c if isinstance(v, str))); s.at += 1
    def note(s, text, c=1): s.k.note(s.sh, s.at, s.start + c - 1, text); s.at += 1
    def gap(s, n=1): s.at += n

def s1():
    k = K("s1"); c = k.sheet("CLIENT LIST")   # plumbing and heating
    k.note(c, 1, 1, "Thornbeck Plumbing & Heating - client list"); 
    t = T(k, c, "customers", 3, "Client Name>name|Contact Person>contact|Tel. No.>phone|Mob>mobile|E-mail>email|Address>address|Post Code>postcode|Boiler make>?|Remarks>notes")
    a = t.q("Marlpit Veterinary Surgery", "Jess Tarn", "01632 960201", None, "desk@marlpit.example", "2 Marlpit Way", "ZZ5 1AA", "Vaillo 24", "Key safe by side gate", mobile="07700900261")
    t.y("Mr R Haddow", None, None, "07700 900202", "haddow@mail.example", "11 Beech Avenue", "ZZ5 1AB")
    t.y("Osprey Lettings Limited", "Nadia Cole", "(01632) 960203", None, "repairs@osprey.example", "Osprey House, Dock Road", "ZZ5 2AC", None, "Invoice monthly")
    t.y("The Copper Kettle", "Bina Rao", "+44 1632 960204", None, "bina@copperkettle.example", "61 High Street", "ZZ5 2AD", "Worsley", phone="01632960204")
    t.q("Whinfield Primary School", "Mr Tolley", 1632960205, None, "office@whinfield.example", "Whinfield Lane", "ZZ5 3AE", phone="01632960205")
    t.m(a, "Marlpit Veterinary Surgery", "Jess Tarn", "01632960201", "07700 900261", None, None, "ZZ5 1AA")
    t.y("Dunlin Court Residents", "Pete Farr", "01632-960206", None, "pete@dunlincourt.example", "Dunlin Court", "ZZ5 3AF")
    t.y("Mrs Ivy Bellweather", None, "01632 960207", None, None, "3 The Paddocks", "ZZ5 4AG", None, "Hard of hearing, please knock")
    t.n("Osprey Lettings Ltd", "Graham", "01632 960288", None, "graham@osprey.example", "14 Station Parade", "ZZ7 7PP")
    t.y("Saffron & Sage Catering", "Dev Anand", "01632 960208", "07700 900208", "dev@saffronsage.example", "Unit 3, Kiln Yard", "ZZ5 4AH")
    t.n("Gorse Hill Farm", None, "01632 960209 ext 4", None, "farm@gorsehill.example", "Gorse Hill", "ZZ5 5AJ")
    t.y("Lionel Quist", None, None, "0044 7700 900210", "quist@mail.example", "9 Weir Cottages", "ZZ5 5AK", mobile="07700900210")
    s = k.sheet("Lads"); t = T(k, s, "staff", 1, "Name>name|Position>role|Pay rate>rate|Mobile>mobile")
    t.y("Craig Thornbeck", "Owner", 42, "07700 900221"); t.y("Danuta Zielak", "Gas engineer", 28.5, "07700 900222")
    t.y("Owen Prosser", "Plumber", "£24.75", "07700 900223", rate=2475); t.y("Kit Mbeki", "Apprentice", 11.9)
    j = k.sheet("Job book 25-26")
    t = T(k, j, "jobs", 1, "JOB NO.>number|Client>customer|Work Required>title|Date booked>starts_on|Date completed>ends_on|STATUS>status|Assigned to>worker|Price ex VAT>price|Notes>notes")
    t.y(3101, "Marlpit Veterinary Surgery", "Replace leaking cylinder", D("2025-09-15"), D("2025-09-16"), "Invoiced", "Danuta Zielak", 1140)
    t.y(3102, "Mr R Haddow", "Annual boiler service", D("2025-09-22"), D("2025-09-22"), "Done", "Danuta Zielak", 85)
    t.y(3103, "The Copper Kettle", "Unblock grease trap", D("2025-10-02"), D("2025-10-02"), "Invoiced", "Owen Prosser", 160.5, "Out of hours")
    t.n(3104, "Osprey Lettings Limited", "New bathroom suite", D("2025-10-13"), D("2025-10-17"), "Done", "Owen Prosser", 2875)
    t.y(3105, "Whinfield Primary School", "Fit three push taps", "20 Oct 2025", "21st October 2025", "Complete", "Owen Prosser", "£312.00", starts_on="2025-10-20", ends_on="2025-10-21", price=31200)
    t.y(3106, "Dunlin Court Residents", "Riser pipe repair", D("2025-11-04"), D("2025-11-06"), "Finished", "Craig Thornbeck", "1,460.50", price=146050)
    t.y(3107, "Mrs Ivy Bellweather", "Stopcock seized", D("2025-11-18"), None, "Cancelled", "Owen Prosser", 70, "Neighbour sorted it")
    t.y(3108, "Saffron and Sage Catering", "Gas interlock install", D("2025-12-01"), D("2025-12-03"), "Invoiced", "Danuta Zielak", 980, customer="Saffron & Sage Catering")
    t.n(3109, "Gorse Hill Farm", "Frost damage to yard tap", D("2025-12-15"), None, "Booked", "Owen Prosser", 130)
    t.y(3110, "Lionel Quist", "Radiator swap x 4", D("2026-01-12"), D("2026-01-13"), "Done", "Owen Prosser", 640)
    t.n(3111, "Mr R Haddow", "Kitchen sink move", D("2026-01-19"), D("2026-01-20"), "Done", "Danuta Zielak", "450 + VAT")
    t.y(3112, "Whinfield Primary School", "Legionella flush", D("2026-02-16"), None, "Scheduled", "Craig Thornbeck", 395)
    t.y(3113, "The Copper Kettle", "Hot water boiler descale", D("2026-02-23"), None, "In progress", "Danuta Zielak", 210)
    t.n(3114, "Dunlin Court Residents", "Pump replacement", D("2026-03-09"), None, "Waiting parts", "Craig Thornbeck", 725)
    t.y(3115, "Marlpit Veterinary Surgery", "Dog wash waste pipe", D("2026-03-16"), None, "Booked", "Owen Prosser", 265)
    t.gap(); t.tot("Total", None, None, None, None, None, None, 9997.5)
    t.note("Everything before 3101 is in the old red book", 2)
    k.comment(j, "C4", "Bina says use the back door after 9pm")
    h = k.sheet("Timesheets"); t = T(k, h, "hours", 1, "Work date>worked_on|Engineer>worker|Job no>job|Hrs>seconds|Comments>notes")
    t.y(D("2025-09-15"), "Danuta Zielak", 3101, 8); t.y(D("2025-09-16"), "Danuta Zielak", 3101, 6.5, "Drained down"); t.y(D("2025-09-22"), "Danuta Zielak", 3102, 1)
    t.y(D("2025-10-02"), "Owen Prosser", 3103, "2.5 hrs", seconds=9000); t.n(D("2025-10-13"), "Owen Prosser", 3104, 8)
    t.y(D("2025-10-20"), "Owen Prosser", 3105, "7h30", seconds=27000); t.y(D("2025-10-21"), "Owen Prosser", 3105, 3.25)
    t.y(D("2025-11-04"), "Craig Thornbeck", 3106, 7); t.y(D("2025-11-05"), "Craig Thornbeck", 3106, 7); t.n(D("2025-11-05"), "Craig Thornbeck", 3106, 7)
    t.y(D("2025-12-01"), "Danuta Zielak", 3108, "8h", seconds=28800); t.y(D("2025-12-02"), "Danuta Zielak", 3108, 7.75); t.n(D("2025-12-03"), "Danuta Zielak", 3108, 75)
    t.y(D("2026-01-12"), "Owen Prosser", 3110, 8); t.y(D("2026-01-13"), "Kit Mbeki", 3110, 5, "Helping Owen"); t.y(D("2026-01-14"), "Kit Mbeki", None, 6, "College day")
    k.save()

def s2():
    k = K("s2"); q = k.sheet("Estimates")   # landscaping; no customer list for quotes that are new
    k.note(q, 1, 1, "GREENLOFT GARDENS"); k.note(q, 2, 1, "Estimates given, latest at the bottom")
    t = T(k, q, "quotes", 4, "Estimate No>number|Quote date (dd/mm/yyyy)>quoted_on|Customer Name>customer|Description>title|Net>net|VAT>vat|Gross>gross|Status>status|Notes>notes")
    t.y("E-040", "03/04/2025", "Tamsin Orde", "Lay 40 sqm turf", 800, 160, 960, "Won", quoted_on="2025-04-03")
    t.y("E-041", "11/04/2025", "Bramblegate Care Home", "Raised beds x 6", 1450, 290, 1740, "Accepted", quoted_on="2025-04-11")
    t.y("E-042", "28/04/2025", "Mr & Mrs Pellew", "Hedge removal", 375, 75, 450, "Lost", "Too dear they said", quoted_on="2025-04-28")
    t.y("E-043", "06/05/2025", "Foxholt Golf Club", "Drainage to 9th green", "£6,200.00", "£1,240.00", "£7,440.00", "Won", quoted_on="2025-05-06", net=620000, vat=124000, gross=744000)
    t.n("E-044", "09/05/2025", "Tamsin Orde", "Shed base", 540, 108, 684, "Sent")
    t.y("E-045", "02/06/2025", "Quarrystone Brewery", "Beer garden planting", 2310.5, 462.1, 2772.6, "Accepted", quoted_on="2025-06-02")
    t.y("E-046", "17/06/2025", "Agnes Whitlow", "Fell dead cherry tree", 260, 52, 312, "Declined", quoted_on="2025-06-17")
    e47 = t.y("E-047", "07/07/2025", "Bramblegate Care Home", "Resin path", 3900, 780, 4680, "Rejected", quoted_on="2025-07-07")
    t.m(e47, "e-047", "07/07/2025", "Bramblegate Care Home", "Resin path", 3900, 780, 4680, "Rejected")
    t.y("E-048", "01/08/2025", "St Oda's Chapel", "Yearly churchyard mowing", 1200, 240, 1440, "Won", quoted_on="2025-08-01")
    t.n("E-049", "12/08/2025", "Foxholt Golf Club", "Bunker edging", 1850, 370, 2220, "Sent")
    t.n("E-049", "12/08/2025", "Foxholt Golf Club", "Bunker edging", 1650, 330, 1980, "Sent", "revised")
    t.n("E-050", "31/09/2025", "Agnes Whitlow", "New fence, 12 panels", 960, 192, 1152, "Sent")
    t.y("E-051", "05/10/2025", "Quarrystone Brewery", "Pergola", 1775, 355, 2130, "Sent", quoted_on="2025-10-05")
    t.n("E-052", "14/10/2025", "Mr & Mrs Pellew", "Patio 30 sqm", "€2,400.00", "€480.00", "€2,880.00", "Draft")
    t.y("E-053", "20/01/2026", "Tamsin Orde", "Replace gate", 310, 62, 372, "Draft", quoted_on="2026-01-20")
    t.y("E-054", "08/02/2026", "St Oda's Chapel", "Yew hedge trim", 220, 44, 264, "Accepted", quoted_on="2026-02-08")
    t.tot("Totals:", None, None, None, 26200.5, 5240.1, 31440.6)
    t.note("NB: prices hold for 30 days")
    j = k.sheet("Jobs"); t = T(k, j, "jobs", 1, "Job Ref>number|Client>customer|Details>title|Site address>site|Start>starts_on|Finish>ends_on|Status>status|Staff>worker|Quoted>price|Skip hired>?")
    t.y("GL-1", "Tamsin Orde", "Turfing", "8 Larch Close", D("2025-04-22"), D("2025-04-23"), "Invoiced", "Rhodri Vance", 800, "yes")
    t.y("GL-2", "Bramblegate Care Home", "Raised beds", "Bramblegate, Mere Road", D("2025-05-12"), D("2025-05-15"), "Invoiced", "Sunniva Lund", 1450)
    t.y("GL-3", "Foxholt Golf Club", "9th green drainage", "Foxholt Lane", D("2025-06-02"), D("2025-06-20"), "Invoiced", "Rhodri Vance", 6200, "yes")
    t.y("GL-4", "Quarrystone Brewery", "Beer garden", "The Maltings", D("2025-07-14"), D("2025-07-18"), "Done", "Sunniva Lund", 2310.5)
    t.y("GL-5", "St Odas Chapel", "Mowing round", "Chapel Hill", D("2025-08-11"), None, "Ongoing", "Rhodri Vance", 1200, customer="St Oda's Chapel")
    t.y("GL-6", "Agnes Whitlow", "Stump grinding", "2 Tannery Row", D("2025-09-03"), D("2025-09-03"), "Completed", "Rhodri Vance", 140)
    t.n("GL-7", "Agnes Whitlaw", "Clear leaves", "2 Tannery Row", D("2025-11-10"), D("2025-11-10"), "Done", "Rhodri Vance", 90)
    t.y("GL-8", "Pinder & Lowe Architects", "Roof terrace planters", "5 Canal Wharf", D("2026-01-26"), None, "Booked", "Sunniva Lund", 1980)
    t.n("GL-9", "Foxholt Golf Club", "Car park verge", "Foxholt Lane", "after Easter", None, "Booked", "Sunniva Lund", 460)
    t.y("GL-10", "St Oda's Chapel", "Yew hedge", "Chapel Hill", D("2026-03-02"), None, "Booked", "Rhodri Vance", 220)
    t.n("GL-11", "Mr & Mrs Pellew", "Pond liner", "Pellew House", D("2026-03-05"), None, "Cancelled", "Sunniva Lund", 350, strike=True)
    c = k.sheet("Regulars"); t = T(k, c, "customers", 1, "Client>name|Mobile>mobile|Address>address|Postcode>postcode")
    t.y("Agnes Whitlow", "07700 900231", "2 Tannery Row", "ZZ8 1CA"); t.y("St Oda's Chapel", "07700 900232", "Chapel Hill", "ZZ8 1CB"); t.y("Foxholt Golf Club", "07700 900233", "Foxholt Lane", "ZZ8 1CC")
    p = k.sheet("Plant prices")
    for r, row in enumerate([("Item", "Pot size", "Trade"), ("Lavender Hidcote", "2L", 3.4), ("Box ball 30cm", "10L", 18), ("Silver birch", "45L", 74.5)], 1):
        p.row(r, row); k.li(p, row[0])
    h = k.sheet("Hours 2025"); t = T(k, h, "hours", 1, "Day>worked_on|Worker>worker|Hours>seconds|Job>job|Work>notes")
    for d, w, n, jn, x in [("2025-04-22", "Rhodri Vance", 8, "GL-1", "Lifting old lawn"), ("2025-04-23", "Rhodri Vance", 7.5, "GL-1", None), ("2025-05-12", "Sunniva Lund", 8, "GL-2", "Sleepers"), ("2025-05-13", "Sunniva Lund", 8, "GL-2", None), ("2025-05-14", "Sunniva Lund", 6, "GL-2", "Rain stopped play"), ("2025-06-02", "Rhodri Vance", 9, "GL-3", None)]:
        t.y(D(d), w, n, jn, x)
    t.y(D("2025-06-03"), "Rhodri Vance", "7:30", "GL-3", "Digger", seconds=27000); t.y(D("2025-07-14"), "Sunniva Lund", "7.5 hrs", "GL-4", seconds=27000)
    t.n(D("2025-07-15"), "Sunniva Lund", 0, "GL-4", "Sick"); t.y(D("2025-08-11"), "Rhodri Vance", 4, "gl-5", job="GL-5")
    t.n(D("2025-11-10"), "Rhodri Vance", 3, "GL-7", "Leaves"); t.tot("Total hours", None, 69)
    k.save()

def s3():
    k = K("s3"); s = k.sheet("Work 2025-26")    # roofing
    t = T(k, s, "jobs", 1, "Job #>number|Customer>customer|Job Description>title|Location>site|Start Date>starts_on|Status>status|Value>price|Notes>notes", fmts={"number": "0000"})
    J = lambda f, n, *a, **o: f(n, *a, number=f"{n:04d}", **o) if f != t.n else f(n, *a, **o)
    J(t.y, 71, "Hollowell Estates", "Re-slate north pitch", "Hollowell Barn", "25/03/2025", "Finished", 7450, starts_on="2025-03-25")
    J(t.y, 72, "Mr T Akande", "Ridge tiles", "19 Cobble Lane", "14/04/2025", "Finished", 420, starts_on="2025-04-14")
    J(t.n, 73, "Ferrybridge Cars", "Flat roof, showroom", "Ferrybridge Garage", D("2025-02-05"), "Finished", 5300)
    J(t.n, 74, "Lydgate Parish Council", "Bus shelter felt", "Lydgate Green", D("2025-09-06"), "Finished", 610)
    J(t.y, 75, "Hollowell Estates", "Gutter clean", "Hollowell Barn", "30/06/2025", "Finished", 180, starts_on="2025-06-30")
    J(t.y, 76, "Selina Crabbe", "Chimney flashing", "4 Orchard Bank", D("2025-07-07"), "Finished", 365)
    J(t.n, 77, "Mr T Akande", "Garage roof", "19 Cobble Lane", D("2025-11-08"), "Finished", 1290)
    J(t.y, 78, "Ferrybridge Cars", "Skylight reseal", "Ferrybridge Garage", "22/09/2025", "Finished", 240, starts_on="2025-09-22")
    J(t.n, 79, "Novak Joinery Works", "Workshop sheeting", "Unit 12, Mill Trading Estate", D("2025-10-12"), "Started", 3875)
    J(t.y, 80, "Lydgate Parish Council", "Pavilion tiles", "Recreation Ground", "17/11/2025", "Started", 2160, "Scaffold by others", starts_on="2025-11-17")
    J(t.y, 81, "Selina Crabbe", "Soffits and fascias", "4 Orchard Bank", "19 January 2026", "Scheduled", 1725, starts_on="2026-01-19")
    J(t.y, 82, "Novak Joinery Works", "Lead valley", "Unit 12, Mill Trading Estate", "2026-02-09", "Scheduled", 890, starts_on="2026-02-09")
    J(t.y, 83, "Hollowell Estates", "Dovecote shingles", "Hollowell Barn", "Mon 16 March 2026", "Scheduled", 2640, starts_on="2026-03-16")
    t.gap(); t.note("Slates come from the yard at Penmoor, ask for Vic")
    i = k.sheet("Invoices sent")
    k.note(i, 1, 1, "Invoice register - Crowstep Roofing")
    k.note(i, 3, 5, "Amounts"); i.merges += ["E3:G3", "A3:A4", "B3:B4", "C3:C4", "D3:D4", "H3:H4"]
    t = T(k, i, "invoices", 4, "Net>net|VAT>vat|Total inc VAT>gross", start=5)
    for c, h in zip((1, 2, 3, 4, 8), ("Invoice\nNumber", "Date issued", "Customer", "Job No.", "Paid (yes/no)")): i.put(3, c, h)
    t.start = 1; t.f = "number issued_on customer job net vat gross status".split(); t.fm = [None, None, None, "0000", "#,##0.00", "#,##0.00", "#,##0.00", None]
    V = lambda f, n, d, c, j, net, p, **o: f(n, D(d), c, j, net, F(f"E{t.at}*0.2", net / 5), F(f"E{t.at}+F{t.at}", net * 6 / 5), p, **({"job": f"{j:04d}"} if f != t.n and j else {}), **o)
    V(t.y, "CR501", "2025-04-02", "Hollowell Estates", 71, 7450, "Yes"); V(t.y, "CR502", "2025-04-16", "Mr T Akande", 72, 420, "Yes")
    V(t.n, "CR503", "2025-05-20", "Ferrybridge Cars", 73, 5300, "Yes"); V(t.n, "CR504", "2025-06-24", "Lydgate Parish Council", 74, 610, "No")
    V(t.y, "CR505", "2025-07-01", "Hollowell Estates", 75, 180, "Yes"); V(t.y, "CR506", "2025-07-15", "Selina Crabbe", 76, 365, "Yes")
    V(t.y, "CR507", "2025-09-30", "Ferrybridge Cars", 78, 240, "No"); V(t.y, "CR508", "2025-10-14", "Lydgate Parish Council", None, 95, "No")
    t.n("CR509", D("2025-11-28"), "Lydgate Parish Council", 80, 1080, F(f"E{t.at}*0.2", 216), F(f"E{t.at}+F{t.at}", 1176), "No")
    t.n("CR510", D("2025-12-05"), "Novak Joinery Works", None, 1500, F("#REF!*0.2", Err("#REF!")), F(f"E{t.at}+F{t.at}", Err("#REF!")), "No")
    t.q("CR511", D("2025-12-19"), "Selina Crabbe", None, 150, F(f"E{t.at}*0.2"), F(f"E{t.at}+F{t.at}"), "No", vat=3000, gross=18000)
    V(t.y, "CR512", "2026-01-13", "Selina Crabbe", None, 75, "No")
    a = t.at; t.tot(None, None, None, "Total", F(f"SUM(E5:E{a-1})", 17465), F(f"SUM(F5:F{a-1})", 3493), F(f"SUM(G5:G{a-1})", 20958))
    k.comment(i, "C11", "Rang twice about this one, cheque promised")
    c = k.sheet("Contacts"); t = T(k, c, "customers", 1, "Company name>name|Main contact>contact|Telephone>phone|Email address>email|Address>address|Postcode>postcode")
    t.y("Hollowell Estates", "Giles Rudd", "01632 960301", "giles@hollowell.example", "Estate Office, Hollowell", "ZZ6 1BA")
    t.y("Mr T Akande", None, "01632 960302", "akande@mail.example", "19 Cobble Lane", "ZZ6 1BB"); f = t.y("Ferrybridge Cars", "Lou", "01632 960303", "lou@ferrybridge.example", "Ferrybridge Garage", "ZZ6 1BC")
    t.y("Lydgate Parish Council", "The Clerk", "01632 960304", "clerk@lydgate.example", "Village Hall", "ZZ6 1BD"); t.y("Selina Crabbe", None, "01632 960305", None, "4 Orchard Bank", "ZZ6 1BE")
    t.y("Novak Joinery Works", "Petra Novak", "01632 960306", "petra@novakjoinery.example", "Unit 12, Mill Trading Estate", "ZZ6 1BF")
    t.m(f, "FERRYBRIDGE CARS", "Lou", "01632 960303", "lou@ferrybridge.example", "Ferrybridge Garage", "ZZ6 1BC")
    t.n("Lidgate Parish Council", None, "01632 960304", "treasurer@lydgate.example", None, None)
    t.n("Old Tannery Flats"); t.n("Wexmoor Stables", None, "01632 96030", "hay@wexmoor.example", "Wexmoor", "ZZ6 1BG")
    k.save()

def s4():
    k = K("s4"); s = k.sheet("Office")   # window cleaning: two tables side by side
    k.note(s, 1, 1, "Clearpane Window Cleaning - who's who")
    t = T(k, s, "customers", 3, "Account name>name|Landline>phone|Email>email|Street>address|Post code>postcode|Gate code>?")
    t.y("Tidewell Offices", "01632 960401", "facilities@tidewell.example", "1 Tidewell Square", "ZZ9 1DA", 4417)
    t.y("Bluebird Nursery School", "01632 960402", "hello@bluebird.example", "Coppice Road", "ZZ9 1DB")
    t.y("Flat 1 Juniper House", "01632 960403", None, "Juniper House", "ZZ9 1DC"); t.y("Flat 2 Juniper House", "01632 960404", None, "Juniper House", "ZZ9 1DC")
    t.y("Marchetti Shoes", "01632 960405", "shop@marchetti.example", "88 High Street", "ZZ9 1DD"); t.y("Dr Lena Voss", "01632 960406", "lvoss@mail.example", "The Gables", "ZZ9 1DE")
    t.n("Gable End Bookshop", "01632 960406", "books@gableend.example", "90 High Street", "ZZ9 1DD")
    t.y("Priory Gate Hotel", "01632 960407", "reception@priorygate.example", "Priory Gate", "ZZ9 1DF"); t.n("Castle Mews", "01632 960408", "a@castlemews.example; b@castlemews.example", "Castle Mews", "ZZ9 1DG")
    t.y("Ropery Studios", "01632 960409", "studio@ropery.example", "The Ropery", "ZZ9 1DH", "none")
    t = T(k, s, "staff", 3, "Employee>name|Role>role|Hourly rate>rate|Mobile no>mobile", start=8)
    t.y("Asha Brook", "Supervisor", 18.5, "07700 900241"); t.y("Denzil Croft", "Cleaner", 13.25, "07700 900242"); t.y("Mila Hartog", "Cleaner", 13.25, "07700 900243"); t.y("Jonty Speight", "Rope access", "£22", "07700 900244", rate=2200)
    t.n("Mila Hartog", "Cleaner", 13.75, "07700 900243"); t.n("Ruben Falk", "Cleaner", "13 - 14", "07700 900245")
    h = k.sheet("Week sheets"); t = T(k, h, "hours", 1, "Staff name>worker|Date worked>worked_on|Hours worked>seconds|Notes>notes")
    def grp(w, f, rows, **o):
        a = t.at
        for i, (d, n, *x) in enumerate(rows): f(w if i == 0 else None, d, n, *x, **({"worker": w} if f != t.n else {}))
        h.merges.append(f"A{a}:A{t.at-1}")
    grp("Asha Brook", t.y, [(D("2026-01-05"), 7.5), (D("2026-01-06"), 7.5), (D("2026-01-07"), 4, "Dentist pm"), (D("2026-01-08"), 8)])
    grp("Denzil Croft", t.y, [(D("2026-01-05"), 8), (D("2026-01-06"), 8.25, "Tidewell lobby"), (D("2026-01-07"), 7.75)])
    t.n("Mila Hartog", D("2026-01-05"), 6); t.y("Jonty Speight", D("2026-01-06"), dt.time and 0.3125, "Abseil, hotel tower", fm={"seconds": "[h]:mm"}, seconds=27000)
    t.y("Jonty Speight", D("2026-01-07"), 0.25, fm={"seconds": "[h]:mm"}, seconds=21600); t.n("Asha", D("2026-01-09"), 5); t.n("Denzil Croft", D("2026-01-08"), 18); t.n("Denzil Croft", D("2026-01-09"), "half day")
    t.y("Asha Brook", 46034, 7, worked_on="2026-01-12", fm={"worked_on": "General"}); t.y("Denzil Croft", 20260112, 7, worked_on="2026-01-12", fm={"worked_on": "General"})
    t.tot("Total for January", None, 94.5); t.note("* half hours only from February")
    i = k.sheet("Bills"); t = T(k, i, "invoices", 2, "Inv No>number|Date issued>issued_on|Payment due>due_on|Client>customer|Ex VAT>net|VAT amount>vat|Total ex\\n(see note)>?|Paid on>paid_on")
    def B(f, n, d, u, c, a, p=None, x=None, **o): return f(n, d, u, c, a, a / 5 if isinstance(a, (int, float)) else None, x, p, **o)
    B(t.y, "W-210", D("2025-11-03"), D("2025-12-03"), "Tidewell Offices", 340, D("2025-11-28")); B(t.y, "W-211", D("2025-11-03"), D("2025-12-03"), "Bluebird Nursery School", 65, D("2025-11-10"), "cash")
    B(t.y, "W-212", D("2025-11-17"), D("2025-12-17"), "Flat 1 Juniper House", 25, D("2025-11-19")); B(t.y, "W-213", D("2025-11-17"), D("2025-12-17"), "Flat 2 Juniper House", 25)
    B(t.n, "W-214", D("2025-11-24"), D("2025-12-24"), "Gable End Bookshop", 30); B(t.y, "W-215", D("2025-12-01"), D("2025-12-31"), "Priory Gate Hotel", 1250, D("2025-12-23"))
    B(t.y, "W-216", "30/12/25", D("2026-01-29"), "Marchetti Shoes", 45, issued_on="2025-12-30"); B(t.n, "W-217", "25-04-26", None, "Dr Lena Voss", 40); B(t.y, "W-218", D("2026-01-15"), D("2026-02-14"), "Ropery Studios", 210)
    B(t.n, None, D("2026-01-15"), D("2026-02-14"), "Tidewell Offices", 340); B(t.n, "W-220", D("2026-01-20"), D("2026-02-19"), "Priory Gate Hotel", -125)
    B(t.n, "W-221", D("2026-01-22"), D("2026-02-21"), "Marchetti", 45); B(t.y, "W-222", D("2026-01-26"), D("2026-02-25"), "Tidewell Offices", 340, D("2026-02-20"))
    t.gap(); t.tot("TOTAL", None, None, None, 2880, 576)
    o = k.sheet("old round", hidden=True); t = T(k, o, "customers", 1, "Name>name|Tel>phone|Address>address")
    t.n("Larkrise Dairy", "01632 960411", "Larkrise"); t.n("Mr Boon", "01632 960412", "5 Ferry Steps"); t.n("Sandbar Cafe", "01632 960413", "Promenade")
    k.save()

def s5():
    k = K("s5", date1904=True); s = k.sheet("Customers"); c = s   # electrician, made on an old Mac
    t = T(k, c, "customers", 1, "Name>name|Contact name>contact|Phone Number>phone|Email>email|Address>address|Postcode>postcode|Comments>notes")
    t.y("J Penrose", None, "01632 960501", "jp@mail.example", "6 Tollgate", "ZZ10 1EA"); t.y("John Penrose", None, "01632 960502", "john@penrose.example", "41 Sea View", "ZZ11 2EB", "No relation to the Tollgate one")
    a = t.q("Quillan Bakery", None, "01632 960503", "orders@quillan.example", "7 Market Hill", "ZZ10 1EC", contact="Rosa Quill")
    t.y("Westering Marina", "Ned Sayle", "01632 960504", "ned@westering.example", "Harbour Office", "ZZ10 1ED"); t.y("Amberley Dance Studio", "Fay", "01632 960505", None, "Old Drill Hall", "ZZ10 1EF")
    t.m(a, "Quillen Bakery", "Rosa Quill", "01632 960503", None, None, "ZZ10 1EC"); t.y("Mrs Edith Fallow", None, "01632 960506", "edith@fallow.example", "2 Rose Cottages", "ZZ10 1EG")
    t.y("Cobbold Print Works", "Ade", "01632 960507", "ade@cobbold.example", "Unit 6, Forge Lane", "ZZ10 1EH"); t.n("Cobbold Print Work", None, None, None, "Unit 9, Dock Street", "ZZ14 1ZZ")
    t.gap(); t.note("Note: ring Westering before 8am only")
    j = k.sheet("Jobs + invoices"); t = T(k, j, "jobs", 1, "Job>number|Customer>customer|Description>title|Start>starts_on|End>ends_on|Electrician>worker|Status>status|Job price>price")
    t.y("5001", "J Penrose", "Extra sockets in study", D("2025-10-06"), D("2025-10-06"), "Hal Wickes", "Invoiced", 145); t.y(5002, "John Penrose", "Full rewire", D("2025-10-13"), D("2025-10-31"), "Hal Wickes", "Invoiced", 4650)
    t.y(5003, "Quillan Bakery", "Three phase oven supply", D("2025-11-03"), D("2025-11-05"), "Noor Aziz", "Invoiced", 1120); t.y(5004, "Westering Marina", "Pontoon lighting", D("2025-11-10"), D("2025-11-21"), "Noor Aziz", "Invoiced", 3380)
    z = t.y(5005, "Amberley Dance Studio", "Fault on stage lights", D("2025-11-24"), D("2025-11-24"), "Hal Wickes", "Done", 95); t.y(5006, "Mrs Edith Fallow", "Replace fusebox", D("2025-12-02"), D("2025-12-02"), "Hal Wickes", "Invoiced", 520)
    t.m(z, 5005, "Amberley Dance Studio", "Fault on stage lights", D("2025-11-24"), D("2025-11-24"), "Hal Wickes", "Done", 95)
    t.n(5007, "Cobbold Print Works", "Machine isolators", D("2026-01-12"), D("2026-01-14"), "Noor Aziz", "Started", 760); t.y(5008, "Westering Marina", "Fuel berth inspection", D("2026-01-20"), None, "Noor Aziz", "Booked", 240)
    t.n(5007, "Cobbold Print Works", "Machine isolators", D("2026-01-12"), D("2026-01-16"), "Noor Aziz", "Started", 760); t.n(5009, "Penrose", "Outside light", D("2026-01-26"), None, "Hal Wickes", "Booked", 80)
    t.q(5010, "Cobbold Print Works", "Emergency lights", D("2026-02-02"), None, "Hal Wickes", "Booked", 318.125, price=31813); t.n(5011, "Quillan Bakery", "Extractor fan", D("2026-02-05"), None, "Hal Wickes", "Booked", 212.375, fm={"price": "General"})
    t.note("Second half of the book: what has been billed so far"); t.gap()
    t = T(k, j, "invoices", t.at, "Invoice No>number|Client>customer|Invoice Date>issued_on|Job number>job|Net amount>net|VAT>vat|Gross amount>gross|Status>status")
    V = lambda f, n, c, d, jn, a, st, **o: f(n, c, D(d), jn, a, F(f"ROUND(E{t.at}*20%,2)", a / 5), F(f"E{t.at}+F{t.at}", a * 6 / 5), st, **o)
    V(t.y, 901, "J Penrose", "2025-10-07", 5001, 145, "Paid"); V(t.y, 902, "John Penrose", "2025-11-03", 5002, 4650, "Paid"); V(t.y, 903, "Quillan Bakery", "2025-11-06", 5003, 1120, "Overdue"); V(t.y, 904, "Westering Marina", "2025-11-24", 5004, 3380, "Paid")
    V(t.y, 905, "MRS EDITH FALLOW", "2025-12-03", 5006, 520, "Paid", customer="Mrs Edith Fallow"); V(t.n, 906, "Cobbold Print Works", "2026-01-19", 5007, 380, "Unpaid"); V(t.y, 907, "Amberley Dance Studio", "2025-11-25", 5005, 95, "Outstanding")
    V(t.n, 908, "Westering Marina", "2026-01-21", "J-5008", 240, "Unpaid"); V(t.n, 909, "Cobbold Print Works", "2026-02-03", 5010, 300, "Unpaid", hide=True)
    t.n(910, "Quillan Bakery", F("TODAY()", D("2026-02-10")), 5003, 60, 12, 72, "Draft", fm={"issued_on": "dd/mm/yyyy"}); V(t.y, 911, "J Penrose", "2026-02-11", None, 50, "Void")
    t.tot("Grand total", None, None, None, 10940, 2188, 13128)
    c.box = "Remember: certificates go out with the invoice"; k.li(c, c.box); k.comment(j, "D3", "Kitchen circuits finished a week late")
    k.save()

def s6():
    k = K("s6"); s = k.sheet("Orders")   # joinery
    t = T(k, s, "jobs", 1, "Job number>number|Customer name>customer|Work>title|Date>starts_on|Completed>ends_on|Assigned to>worker|Price inc VAT>price|Status>status|Timber>?")
    t.y("A17", "Hazelmere Homes", "Six oak doors", "3 Feb 2025", "14 Feb 2025", "Wim Decker", 3120, "Complete", "oak", starts_on="2025-02-03", ends_on="2025-02-14"); t.y("A18", "Mossop Dental", "Reception counter", "10th March 2025", "21st March 2025", "Wim Decker", 2640, "Complete", "birch ply", starts_on="2025-03-10", ends_on="2025-03-21")
    t.y("A19", "Kerensa Dole", "Alcove shelves", "April 7, 2025", "April 8, 2025", "Lotte Crane", "£576", "Complete", starts_on="2025-04-07", ends_on="2025-04-08", price=57600); t.y("A20", "Hazelmere Homes", "Staircase", "5 May 2025", "30 May 2025", "Wim Decker", "GBP 7,440.00", "Complete", "ash", starts_on="2025-05-05", ends_on="2025-05-30", price=744000)
    t.n("A21", "Tolvan Theatre", "Stage steps", "9 June", None, "Lotte Crane", 900, "Complete"); t.y("A22", "Tolvan Theatre", "Box office hatch", "16 June 2025", "17 June 2025", "Lotte Crane", 408, "Complete", starts_on="2025-06-16", ends_on="2025-06-17")
    t.y("A23", "Rook & Daughters", "Shopfront", "7 July 2025", "25 July 2025", "Wim Decker", 9360, "Complete", "accoya", starts_on="2025-07-07", ends_on="2025-07-25"); t.n("A24", "Kerensa Dole", "Window seat", "4 Aug 2025", "6 Aug 2025", "Lotte Crane", "1.200,50", "Complete")
    t.y("A25", "Mossop Dental", "Cupboard doors", "8 Sept 2025", "10 Sept 2025", "Lotte Crane", 744, "Complete", starts_on="2025-09-08", ends_on="2025-09-10"); t.n("A26", "Rook & Daughters", "Counter top", "6 Oct 2025", "3 Oct 2205", "Wim Decker", 1080, "Complete")
    t.y("A27", "Sprocket Cycles", "Display plinths", "12 Jan 2026", None, "Lotte Crane", "1,320", "In Progress", "mdf", starts_on="2026-01-12", price=132000); t.y("A28", "Hazelmere Homes", "Skirting, plot 4", "2 Feb 2026", None, "Wim Decker", 1860, "Scheduled", starts_on="2026-02-02"); t.n("A29", "Sprocket Cycles", "Workbench", "9 Feb 2026", None, "Wim Decker", "TBC", "Scheduled")
    k.comment(s, "G5", "Includes the newel posts")
    q = k.sheet("Quotes 2026"); t = T(k, q, "quotes", 1, "Quote ref>number|Customer>customer|Date>quoted_on|Description>title|Total>gross|Job no>job")
    t.n("Q88", "Hazelmere Homes", D("2026-01-08"), "Skirting, plot 4", 1860, "A28"); t.n("Q89", "Sprocket Cycles", D("2026-01-09"), "Display plinths", 1320, "A27"); t.n("Q90", "Kerensa Dole", D("2026-01-22"), "Bookcase", 840); t.n("Q91", "Mossop Dental", D("2026-01-29"), "Waiting room bench", 1140)
    v = k.sheet("Sales ledger"); t = T(k, v, "invoices", 1, "Invoice Ref>number|Customer>customer|Date issued>issued_on|Due>due_on|Net>net|VAT>vat|Total>gross|Status>status|Job>job")
    N = lambda n, c, d, u, a, st, j, f=None, **o: (f or t.y)(n, c, D(d), F(f"C{t.at}+30", D(u)), a, F(f"E{t.at}*0.2", a / 5), F(f"SUM(E{t.at}:F{t.at})", a * 6 / 5), st, j, fm={"due_on": "dd/mm/yyyy"}, **o)
    N("HJ-1", "Hazelmere Homes", "2025-02-17", "2025-03-19", 2600, "Paid", "A17"); N("HJ-2", "Mossop Dental", "2025-03-24", "2025-04-23", 2200, "Paid", "A18"); N("HJ-3", "Kerensa Dole", "2025-04-09", "2025-05-09", 480, "Paid", "a19", job="A19"); N("HJ-4", "Hazelmere Homes", "2025-06-02", "2025-07-02", 6200, "Paid", "A20")
    N("HJ-5", "Tolvan Theatre", "2025-06-13", "2025-07-13", 750, "Paid", "A21", t.n); N("HJ-6", "Tolvan Theatre", "2025-06-18", "2025-07-18", 340, "Paid", "A22"); N("HJ-7", "Rook and Daughters", "2025-07-28", "2025-08-27", 7800, "Paid", "A23", customer="Rook & Daughters")
    t.n("HJ-8", "Mossop Dental", D("2025-09-12"), D("2025-10-12"), F("[1]Rates!B4*4", 620), 124, 744, "Unpaid", "A25"); N("HJ-9", "Mossop Dental", "2025-09-15", "2025-10-15", 60, "Overdue", None); N("HJ-10", "Sprocket Cycles", "2026-01-30", "2026-03-01", 550, "Unpaid", "A27")
    t.n("HJ-11", "Hazelmere Homes", D("2026-02-10"), F(f"C{t.at}+30", D("2026-02-24")), 400, 80, 480, "Unpaid", None, fm={"due_on": "dd/mm/yyyy"})
    for _ in range(3): v.put(t.at, 7, F(f'IF(E{t.at}="","",E{t.at}+F{t.at})', "")); t.gap()
    t.tot("Total to date", None, None, None, 22000, 4400, 26400)
    c = k.sheet("Addresses"); t = T(k, c, "customers", 1, "Customer>name|Contact>contact|Phone>phone|Address>address|Post code>postcode")
    t.y("Hazelmere Homes", "Bryn Oakes", "01632 960601", "Site Office, Hazelmere", "ZZ12 1FA"); t.y("Mossop Dental", "Ines", "01632 960602", "20 Bridge Street", "ZZ12 1FB"); t.y("Kerensa Dole", None, "01632 960603", "15 Quarry Bank", "ZZ12 1FC")
    t.y("Tolvan Theatre", "Stage door", "01632 960604", "Tolvan Square", "ZZ12 1FD"); t.y("Rook & Daughters", "Meg Rook", "01632 960605", "3 The Shambles", "ZZ12 1FE"); t.y("Sprocket Cycles", "Zed", "01632 960606", "Arch 8, Viaduct Road", "ZZ12 1FF")
    n = k.sheet("Scratch", hidden=True); k.note(n, 2, 2, "waste factor 12 percent on oak"); k.note(n, 5, 1, "ask Wim about the bandsaw guard")
    k.save()

def s7():
    k = K("s7"); s = k.sheet("Call-outs")   # locksmith
    k.note(s, 1, 2, "Keyward Locks: call-out log"); k.note(s, 1, 8, "Printed for the accountant")
    t = T(k, s, "jobs", 2, "Ref no>?|Job ID>number|Client name>customer|Date>starts_on|Details>title|Location>site|Engineer>worker|Value>price|Status>status")
    t.y("a", "K700", "Beacon Student Lets", "14/01/2026", "Change 5 cylinders", "22 Beacon Street", "Ola Finnis", 285, "Done", starts_on="2026-01-14"); t.y("b", "K701", "Mr S Yardley", "16/01/2026", "Locked out", "3 Elm Close", "Ola Finnis", 75, "Done", starts_on="2026-01-16")
    t.n("a", "K702", "Copperfield Library", "03/02/2026", "Door closer", "Civic Square", "Bastian Roe", 140, "Done"); t.y("a", "K703", "Vantage Gym", "02/02/2026", "Digital keypad", "Retail Park", "Bastian Roe", 330, "Done", starts_on="2026-02-02")
    t.y("a", "K704", "Beacon Student Lets", "19/02/2026", "Window locks", "24 Beacon Street", "Ola Finnis", 198, "Invoiced", starts_on="2026-02-19"); t.n("b", "K705", "Mrs P Lomax", "05/03/2026", "Snapped key", "8 Mill Lane", "Ola Finnis", 65, "Done")
    t.y("a", "K706", "Iverley Pharmacy", "24/02/2026", "Safe opening", "11 Parade", "Bastian Roe", 410, "Invoiced", starts_on="2026-02-24"); t.y("b", "K707", "Mr S Yardley", "26/02/2026", "Fit five lever deadlock", "3 Elm Close", "Ola Finnis", 120, "Finished", starts_on="2026-02-26")
    t.y("a", "K708", "Vantage Gym", "13/03/2026", "Locker master key", "Retail Park", "Bastian Roe", 90, "Ongoing", starts_on="2026-03-13"); t.n("a", "K709", "Iverley Pharmacy", "10/03/2026", "Shutter lock", "11 Parade", "Bastian Roe", 155, "Booked")
    t.y("a", "K710", "Copperfield Library", "17/03/2026", "Display case locks", "Civic Square", "Ola Finnis", 260, "Booked", starts_on="2026-03-17"); t.n("b", None, "Mrs P Lomax", "18/03/2026", "Garage handle", "8 Mill Lane", "Ola Finnis", 55, "Booked")
    t.n("b", "K712", "Mrs P Lomax", "19/03/2026", "Porch lock", "8 Mill Lane", "Ola Finnis", 80, "Booked", hide=True); t.n("b", "K713", "Mrs P Lomax", "20/03/2026", "Cat flap lock", "8 Mill Lane", "Ola Finnis", 30, "Booked", hide=True)
    t.y("a", "K714", "Beacon Student Lets", "23/03/2026", "Fire door latch", "26 Beacon Street", "Bastian Roe", 115, "Scheduled", starts_on="2026-03-23")
    h = k.sheet("Time"); k.note(h, 1, 1, "January 2026"); H = "Date>worked_on|Engineer>worker|Job ref>job|Time>seconds|Comments>notes"
    t = T(k, h, "hours", 2, H)
    t.y(D("2026-01-14"), "Ola Finnis", "K700", 3.5); t.y(D("2026-01-15"), "Bastian Roe", None, 8, "Van stock take"); t.y(D("2026-01-16"), "Ola Finnis", "K701", 1.25); t.y(D("2026-01-19"), "Bastian Roe", None, "7h 30".replace(" ", ""), "Trade show", seconds=27000); t.tot("Sub total", None, None, 20.25)
    t.note("Second month starts here"); t = T(k, h, "hours", t.at, H)
    t.y(D("2026-02-02"), "Bastian Roe", "K703", 4); t.n(D("2026-02-03"), "Bastian Roe", "K702", 2); t.y(D("2026-02-19"), "Ola Finnis", "K704", 3); t.y(D("2026-02-24"), "Bastian Roe", "k 706", 5.5, "Drilled twice", job="K706"); t.y(D("2026-02-26"), "Ola Finnis", "K707", 2); t.n(D("2026-02-27"), "Ola Finnis", "K707", 0.1, "Phone call"); t.n(D("2026-02-27"), "Ola Finnas", "K707", 1)
    t.tot("Sub total", None, None, 17.6)
    w = k.sheet("Locksmiths"); t = T(k, w, "staff", 1, "Engineer>name|Role>role|Mobile>mobile")
    t.y("Ola Finnis", "Owner", "07700 900291"); t.y("Bastian Roe", "Locksmith", "07700 900292")
    q = k.sheet("Quotations"); t = T(k, q, "quotes", 1, "Quote #>number|Client>customer|Date>quoted_on|Description>title|Net amount>net|Status>status|Won by>?")
    t.y("Q-15", "Vantage Gym", D("2026-01-21"), "Digital keypad", 330, "Accepted", "Bastian"); t.y("Q-16", "Iverley Pharmacy", D("2026-02-13"), "New safe, bolted down", 1290, "Sent"); t.n("Q-17", "Beacon Student Lets", D("2026-02-16"), "Master key suite", "1.2k", "Sent")
    t.y("Q-18", "Copperfield Library", D("2026-02-18"), "Access cards, staff door", "£2,150.5", "Draft", net=215050); t.n("Q-19", "Vantage Gym", D("2026-02-25"), "Turnstile", 3400, "Thinking about it"); t.y("Q-20", "Harbour Lights Guest House", D("2026-03-04"), "Twelve room locks", 1680, "Lost"); t.n("Q-21", "Iverley Pharmacy", D("2026-03-17"), "Grille", F("E3/0", Err("#DIV/0!")), "Sent")
    c = k.sheet("People"); t = T(k, c, "customers", 2, "Client>name|Contact>contact|Telephone No>phone|Cell>mobile|E Mail>email|Address>address|Postcode>postcode|Note>notes")
    k.note(c, 1, 3, "How to reach them"); c.merges.append("C1:E1")
    b = t.q("Beacon Student Lets", "Tove Lind", "01632 960701", None, None, "22 Beacon Street", "ZZ13 1GA", email="tove@beaconlets.example"); t.y("Mr S Yardley", None, None, "07700 900271", None, "3 Elm Close", "ZZ13 1GB")
    t.y("Copperfield Library", "Front desk", "01632 960703", None, "desk@copperfield.example", "Civic Square", "ZZ13 1GC"); t.q("Vantage Gym", "Rico", 1632960704, None, "rico@vantage.example", "Retail Park", "ZZ13 1GD", "Opens at six", phone="01632960704")
    t.y("Mrs P Lomax", None, None, "07700 900275", None, "8 Mill Lane", "ZZ13 1GE"); t.y("Iverley Pharmacy", "Mr Sen", "01632 960706", None, "sen@iverley.example", "11 Parade", "ZZ13 1GF")
    t.m(b, "Beacon Student Lets", "Tove Lind", None, None, "tove@beaconlets.example", "22 Beacon Street", "ZZ13 1GA"); t.n("Mr G Yardley", None, None, "07700 900271", None, None, None); t.n("Harebell Cottage", None, "01632 960708 / 01632 960709", None, None, "Harebell Lane", "ZZ13 1GH")
    k.save()

def s8():
    k = K("s8"); s = k.sheet("SALES")   # painting and decorating
    k.note(s, 1, 1, "Fennimore Decorators"); k.note(s, 2, 1, "Last updated by Joan, 27 Feb")
    t = T(k, s, "invoices", 4, "INV>number|DATE (dd/mm/yy)>issued_on|CLIENT>customer|JOB NO>job|SUBTOTAL>net|VAT>vat|INVOICE TOTAL>gross|PAID>status|NOTES>notes")
    t.y(1201, "04/08/25", "Larksfoot Hotel", "D-31", 1800, 360, 2160, "Yes", issued_on="2025-08-04"); t.y(1202, "11/08/25", "Mr Emrys Vane", "D-32", 640, 128, 768, "yes", issued_on="2025-08-11"); t.y(1203, "01/09/25", "Oriel Court Flats", "D-33", 2950, 590, 3540, "Yes", issued_on="2025-09-01")
    t.n(1204, "08/09/25", "Mr Emrys Vane", None, 90, 18, 108, 50); t.y(1205, "22/09/25", "Teasel Tea Rooms", "D-34", 415.5, 83.1, 498.6, "Yes", issued_on="2025-09-22"); t.y(1206, "06/10/25", "Larksfoot Hotel", "D-35", "£1,125.00", "£225.00", "£1,350.00", "No", "Chase Marie", issued_on="2025-10-06", net=112500, vat=22500, gross=135000)
    x = t.y(1207, "20/10/25", "Wendle Community Hall", "D-36", 780, 156, 936, "Yes", issued_on="2025-10-20"); t.m(x, "1207", "20/10/25", "Wendle Community Hall", "D-36", 780, 156, 936, "Yes")
    t.n(1208, "03/11/25", "Oriel Court Flats", "D-33", "(250)", "(50)", "(300)", "No", "credit for the skirting"); t.y(1209, "10/11/25", "Dr Farida Moss", "D-37", 560, 112, 672, "Yes", issued_on="2025-11-10")
    t.n(1210, "24/11/25", "Teasel Tea Rooms", None, 0.2, 0.04, 0.24, "No", fm={"net": "0%"}); t.y(1211, "12/01/26", "Larksfoot Hotel", "D-38", 2240, 448, 2688, "No", issued_on="2026-01-12"); t.n(1212, "19/01/26", "Oriel Court Flat", None, 135, 27, 162, "No"); t.y(1213, "02/02/26", "Wendle Community Hall", None, 45, 9, 54, "No", issued_on="2026-02-02")
    t.tot("TOTALS", None, None, None, 11781, 2356.2, 14137.2); t.note("Key: Yes means the money is in the bank"); k.comment(s, "H10", "Marie says end of month")
    j = k.sheet("Diary"); t = T(k, j, "jobs", 1, "Job No.>number|Customer>customer|Booked>starts_on|Finish date>ends_on|Description>title|Status>status|Staff>worker|Quoted>price|Paint colour>?")
    t.y("D-31", "Larksfoot Hotel", D("2025-07-21"), D("2025-08-01"), "Ballroom ceiling", "Invoiced", "Joan Fennimore", 1800, "Chalk white"); t.y("D-32", "Mr Emrys Vane", D("2025-08-04"), D("2025-08-07"), "Hall, stairs and landing", "Invoiced", "Piotr Zawada", 640, "Moss"); t.y("D-33", "Oriel Court Flats", D("2025-08-11"), D("2025-08-29"), "Outside railings and doors", "Invoiced", "Piotr Zawada", 2950, "Black")
    t.y("D-34", "Teasel Tea Rooms", D("2025-09-15"), D("2025-09-17"), "Wallpaper, front room", "Invoiced", "Joan Fennimore", 415.5); t.y("D-35", "Larksfoot Hotel", D("2025-09-24"), D("2025-10-01"), "Rooms 12 to 15", "Invoiced", "Piotr Zawada", 1125, "Pebble"); t.y("D-36", "Wendle Community Hall", D("2025-10-13"), D("2025-10-16"), "Kitchen and toilets", "Invoiced", "Joan Fennimore", 780)
    t.y("D-37", "Dr Farida Moss", D("2025-10-27"), D("2025-10-30"), "Consulting room", "Invoiced", "Piotr Zawada", 560, "Eggshell"); t.y("D-38", "Larksfoot Hotel", D("2025-12-01"), D("2025-12-19"), "Corridors", "Invoiced", "Piotr Zawada", 2240, "Pebble"); a = t.at
    t.n("D-39", "Dr Farida Moss", D("2026-02-09"), None, "Waiting room", "Booked", "Joan Fennimore", 600); t.n("D-40", "Dr Farida Moss", D("2026-02-16"), None, "Office", "Booked", "Joan Fennimore", None); j.merges.append(f"H{a}:H{a+1}")
    t.n("D-41", "Mr Emrys Vane", D("2026-02-23"), None, "Two bedrooms", "Booked", "Joan Fennimore", "USD 700"); t.y("D-42", "Tern Island Boatyard", D("2026-03-02"), None, "Varnish office floor", "Booked", "Piotr Zawada", 350); t.y("D-43", "Teasel Tea Rooms", D("2026-03-16"), None, "Shop sign", "Booked", "Joan Fennimore", 125)
    e = k.sheet("Team"); t = T(k, e, "staff", 1, "Employee>name|Trade>role|Rate per hour>rate|Tel>phone|Email>email|Start year>?")
    t.y("Joan Fennimore", "Decorator", 32, "01632 960801", "joan@fennimore.example", 2009); t.y("Piotr Zawada", "Decorator", 21.5, "01632 960802", "piotr@fennimore.example", 2018); t.y("Skye Rennick", "Trainee", 12.6, "01632 960803", None, 2025); t.n("Lorcan Bray", "Labourer", 13, "01632 960804", None, 2021, strike=True)
    h = k.sheet("Hrs"); t = T(k, h, "hours", 1, "Staff>worker|Date>worked_on|Hrs>seconds|Job no.>job|Description>notes")
    for w, d, n, jn, x in [("Piotr Zawada", "2025-08-04", 8, "D-32", "Sanding"), ("Piotr Zawada", "2025-08-05", 8, "D-32", "Undercoat"), ("Piotr Zawada", "2025-08-06", 7.5, "D-32", "Top coat"), ("Skye Rennick", "2025-08-05", 6, "D-32", "Masking up"), ("Joan Fennimore", "2025-09-15", 7, "D-34", "Stripping"), ("Joan Fennimore", "2025-09-16", 8.5, "D-34", "Hanging"), ("Skye Rennick", "2025-10-13", 7, "D-36", None), ("Joan Fennimore", "2025-10-13", 7, "D-36", None), ("Piotr Zawada", "2025-10-27", 8, "D-37", None)]:
        t.y(w, D(d), n, jn, x)
    t.n("Lorcan Bray", D("2025-08-11"), 8, "D-33", "Scaffold"); t.n("Piotr Zawada", D("2025-12-01"), -2, "D-38"); t.y("Piotr Zawada", D("2025-12-02"), "8 hrs", "D-38", seconds=28800); t.n("Joan Fennimore", D("2026-02-09"), 5, "D-39"); t.tot("Total", None, 86)
    c = k.sheet("Phone book"); t = T(k, c, "customers", 1, "Company>name|Contact>contact|Tel>phone|Mob>mobile|Address>address|Post code>postcode")
    t.y("Larksfoot Hotel", "Marie", "01632 960811", None, "Cliff Road", "ZZ15 1HA"); t.y("Mr Emrys Vane", None, None, "07700 900281", "12 Ladder Hill", "ZZ15 1HB"); t.y("Oriel Court Flats", "Caretaker", "01632 960813", None, "Oriel Court", "ZZ15 1HC"); t.y("Teasel Tea Rooms", "Biddy", "01632 960814", "07700 900284", "1 Green Lane", "ZZ15 1HD")
    t.y("Wendle Community Hall", None, "01632 960815", None, "Wendle", "ZZ15 1HE"); t.y("Dr Farida Moss", None, "01632 960816", None, "The Surgery, Low Street", "ZZ15 1HF"); t.n("Fernley Kennels", None, "0163 960817", None, "Fernley", "ZZ15 1HG"); t.y("Teazel Tea Rooms", "Hugh", "01632 960899", None, "Pier Approach", "ZZ16 9JJ")
    k.save()

if __name__ == "__main__":
    for f in (s1, s2, s3, s4, s5, s6, s7, s8): f()

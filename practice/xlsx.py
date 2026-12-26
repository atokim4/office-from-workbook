"""A tiny .xlsx writer (standard library only). Unlike the usual ones it can write what real workbooks contain:
formulas with stale, missing or error values, the 1904 calendar, hidden and crossed-out rows, comments, text boxes."""
import datetime as dt
import zipfile
from xml.sax.saxutils import escape, quoteattr

HIDDEN, STATE, EPOCH = ("", ' hidden="1"'), ("", ' state="hidden"'), ("", ' date1904="1"')


class Err(str):
    """An error value such as #REF!"""


class F:
    """A formula and the value stored beside it (None = nothing stored)."""

    def __init__(self, formula, stored=None):
        self.formula, self.stored = formula, stored


def col(n):
    s = ""
    while n:
        n, r = divmod(n - 1, 26)
        s = chr(65 + r) + s
    return s


class Sheet:
    def __init__(self, name, hidden=False):
        self.name, self.hidden = name, hidden
        self.cells, self.hidden_rows, self.merges, self.comments, self.box = {}, set(), [], {}, None

    def put(self, r, c, v, fmt=None, strike=False):
        self.cells[r, c] = (v, fmt, strike)

    def row(self, r, values, fmts=(), strike=False, start=1):
        for i, v in enumerate(values):
            if v is not None:
                self.put(r, start + i, v, fmts[i] if i < len(fmts) else None, strike)


class Book:
    def __init__(self, date1904=False):
        self.sheets, self.date1904 = [], date1904

    def sheet(self, name, hidden=False):
        s = Sheet(name, hidden)
        self.sheets.append(s)
        return s

    def serial(self, d):
        base = dt.datetime(1904, 1, 1) if self.date1904 else dt.datetime(1899, 12, 30)
        if not isinstance(d, dt.datetime):
            d = dt.datetime(d.year, d.month, d.day)
        n = (d - base) / dt.timedelta(days=1)
        return int(n) if n == int(n) else n

    def save(self, path):
        styles, strings = {(None, False): 0}, {}

        def value(v):
            if isinstance(v, Err):
                return ' t="e"', f"<v>{v}</v>"
            if isinstance(v, bool):
                return ' t="b"', f"<v>{int(v)}</v>"
            if isinstance(v, str):
                return ' t="s"', f"<v>{strings.setdefault(v, len(strings))}</v>"
            if isinstance(v, dt.date):
                v = self.serial(v)
            return "", f"<v>{v!r}</v>"

        def cell(r, c, v, fmt, strike):
            if fmt is None and isinstance(v, dt.date):
                fmt = "dd/mm/yyyy"
            s = styles.setdefault((fmt, strike), len(styles))
            if isinstance(v, F):
                t, x = ("", "") if v.stored is None else value(v.stored)
                if isinstance(v.stored, str) and not isinstance(v.stored, Err):
                    t, x = ' t="str"', f"<v>{escape(v.stored)}</v>"
                body = f"<f>{escape(v.formula.lstrip('='))}</f>{x}"
            else:
                t, body = value(v)
            return f'<c r="{col(c)}{r}" s="{s}"{t}>{body}</c>'

        ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
        rel = "http://schemas.openxmlformats.org/officeDocument/2006/relationships"
        head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n'
        parts, types, book_rels, book_sheets = {}, [], [], []
        for i, sh in enumerate(self.sheets, 1):
            rows = {}
            for (r, c), x in sorted(sh.cells.items()):
                rows.setdefault(r, []).append(cell(r, c, *x))
            for r in sh.hidden_rows:
                rows.setdefault(r, [])
            xml = "".join(f'<row r="{r}"{HIDDEN[r in sh.hidden_rows]}>{"".join(cs)}</row>' for r, cs in sorted(rows.items()))
            tail, rels = "", []
            if sh.merges:
                tail += f'<mergeCells count="{len(sh.merges)}">' + "".join(f'<mergeCell ref="{m}"/>' for m in sh.merges) + "</mergeCells>"
            if sh.box:
                rels.append(f'<Relationship Id="rId1" Type="{rel}/drawing" Target="../drawings/drawing{i}.xml"/>')
                tail += '<drawing r:id="rId1"/>'
                types.append(f'<Override PartName="/xl/drawings/drawing{i}.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>')
                parts[f"xl/drawings/drawing{i}.xml"] = (
                    '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
                    '<xdr:twoCellAnchor><xdr:from><xdr:col>9</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>1</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>'
                    '<xdr:to><xdr:col>12</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>5</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:to>'
                    '<xdr:sp macro="" textlink=""><xdr:nvSpPr><xdr:cNvPr id="2" name="TextBox 1"/><xdr:cNvSpPr txBox="1"/></xdr:nvSpPr><xdr:spPr/>'
                    f'<xdr:txBody><a:bodyPr/><a:p><a:r><a:t>{escape(sh.box)}</a:t></a:r></a:p></xdr:txBody></xdr:sp><xdr:clientData/></xdr:twoCellAnchor></xdr:wsDr>')
            if sh.comments:
                rels.append(f'<Relationship Id="rId2" Type="{rel}/comments" Target="../comments{i}.xml"/>')
                types.append(f'<Override PartName="/xl/comments{i}.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.comments+xml"/>')
                parts[f"xl/comments{i}.xml"] = f"<comments {ns}><authors><author>Office</author></authors><commentList>" + "".join(
                    f'<comment ref="{at}" authorId="0"><text><r><t>{escape(t)}</t></r></text></comment>' for at, t in sh.comments.items()) + "</commentList></comments>"
            if rels:
                parts[f"xl/worksheets/_rels/sheet{i}.xml.rels"] = f'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">{"".join(rels)}</Relationships>'
            parts[f"xl/worksheets/sheet{i}.xml"] = f"<worksheet {ns}><sheetData>{xml}</sheetData>{tail}</worksheet>"
            types.append(f'<Override PartName="/xl/worksheets/sheet{i}.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>')
            book_rels.append(f'<Relationship Id="rId{i}" Type="{rel}/worksheet" Target="worksheets/sheet{i}.xml"/>')
            book_sheets.append(f'<sheet name={quoteattr(sh.name)} sheetId="{i}"{STATE[sh.hidden]} r:id="rId{i}"/>')
        n = len(self.sheets)
        book_rels += [f'<Relationship Id="rId{n + 1}" Type="{rel}/styles" Target="styles.xml"/>', f'<Relationship Id="rId{n + 2}" Type="{rel}/sharedStrings" Target="sharedStrings.xml"/>']
        fmts = {f: 164 + i for i, f in enumerate(sorted({f for f, _ in styles if f}))}
        parts["xl/styles.xml"] = (
            f'<styleSheet {ns}><numFmts count="{len(fmts)}">' + "".join(f'<numFmt numFmtId="{i}" formatCode={quoteattr(f)}/>' for f, i in fmts.items()) + "</numFmts>"
            '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><strike/><sz val="11"/><name val="Calibri"/></font></fonts>'
            '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders>'
            f'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="{len(styles)}">'
            + "".join(f'<xf numFmtId="{fmts.get(f, 0)}" fontId="{int(k)}" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>' for f, k in styles) + "</cellXfs></styleSheet>")
        parts["xl/sharedStrings.xml"] = f"<sst {ns}>" + "".join(f'<si><t xml:space="preserve">{escape(s)}</t></si>' for s in strings) + "</sst>"
        parts["xl/workbook.xml"] = f'<workbook {ns}><workbookPr{EPOCH[self.date1904]}/><sheets>{"".join(book_sheets)}</sheets></workbook>'
        parts["xl/_rels/workbook.xml.rels"] = f'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">{"".join(book_rels)}</Relationships>'
        parts["_rels/.rels"] = f'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="{rel}/officeDocument" Target="xl/workbook.xml"/></Relationships>'
        main = "application/vnd.openxmlformats-officedocument.spreadsheetml"
        parts["[Content_Types].xml"] = (
            '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            f'<Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="{main}.sheet.main+xml"/>'
            f'<Override PartName="/xl/styles.xml" ContentType="{main}.styles+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="{main}.sharedStrings+xml"/>{"".join(types)}</Types>')
        with zipfile.ZipFile(path, "w", zipfile.ZIP_DEFLATED) as z:
            for name in sorted(parts):
                z.writestr(zipfile.ZipInfo(name, (2026, 1, 1, 0, 0, 0)), head + parts[name], zipfile.ZIP_DEFLATED)

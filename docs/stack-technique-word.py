"""Refait docs/stack-technique.docx à partir de docs/stack-technique.md.

Usage, depuis la racine du dépôt : python docs/stack-technique-word.py   (exige python-docx)
Même mise en page que les guides des utilisateurs (docs/guide-utilisateurs/word/generer.py) :
A4, Arial, titres indigo, page de titre, sommaire, pied de page numéroté.
Ne gère que le Markdown du document : titres, paragraphes, listes, tableaux, blocs de code,
gras, code en ligne, liens.
Le sommaire se remplit à l'ouverture dans Word : clic droit, Mettre à jour les champs.
"""
import re
from pathlib import Path

from docx import Document
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_BREAK
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor

DOCS = Path(__file__).resolve().parent
SRC, OUT = DOCS / "stack-technique.md", DOCS / "stack-technique.docx"
INDIGO = RGBColor(0x23, 0x21, 0x5C)
GREY = RGBColor(0x55, 0x55, 0x55)
TEXT_W = 17.0  # cm : A4, marges de 2 cm

INLINE = re.compile(r"(\*\*.+?\*\*|`[^`]+`|\[[^\]]+\]\([^)]+\))")
LINK = re.compile(r"\[([^\]]+)\]\(([^)]+)\)")


def plain(text):
    return LINK.sub(r"\1", text).replace("**", "").replace("`", "")


def add_inline(par, text, bold=False, size=None):
    for part in INLINE.split(text):
        if not part:
            continue
        if part.startswith("**") and part.endswith("**") and len(part) > 4:
            add_inline(par, part[2:-2], True, size)
            continue
        if part.startswith("`") and part.endswith("`"):
            run = par.add_run(part[1:-1])
            run.font.name = "Consolas"
        elif LINK.fullmatch(part):
            add_inline(par, LINK.fullmatch(part).group(1), bold, size)
            continue
        else:
            run = par.add_run(part)
        run.bold = bold or None
        if size:
            run.font.size = Pt(size)


def shade(element, fill):
    shd = OxmlElement("w:shd")
    shd.set(qn("w:val"), "clear")
    shd.set(qn("w:color"), "auto")
    shd.set(qn("w:fill"), fill)
    element.append(shd)


def add_table(doc, rows):
    header, body = rows[0], rows[2:]
    all_rows = [header] + body
    n = len(header)
    # Chaque colonne loge au moins son mot le plus long ; le reste se partage selon le contenu.
    mins = [0.2 * max(len(w) for r in all_rows for w in plain(r[i]).split() or [""]) + 0.5 for i in range(n)]
    weights = [max(8, min(60, max(len(plain(r[i])) for r in all_rows))) for i in range(n)]
    spare = max(0.0, TEXT_W - sum(mins))
    widths = [m + spare * w / sum(weights) for m, w in zip(mins, weights)]
    widths = [w * TEXT_W / sum(widths) for w in widths]

    table = doc.add_table(rows=len(all_rows), cols=n)
    table.style = "Table Grid"
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    table.autofit = False
    for i, w in enumerate(widths):
        table.columns[i].width = Cm(w)
    for r, cells in enumerate(all_rows):
        row = table.rows[r]
        trpr = row._tr.get_or_add_trPr()
        trpr.append(OxmlElement("w:cantSplit"))
        if r == 0:
            trpr.append(OxmlElement("w:tblHeader"))
        for c, text in enumerate(cells):
            cell = row.cells[c]
            cell.width = Cm(widths[c])
            par = cell.paragraphs[0]
            add_inline(par, text, bold=(r == 0), size=9.5)
            if r == 0:
                shade(cell._tc.get_or_add_tcPr(), "F5EFE0")
                par.paragraph_format.keep_with_next = True
    doc.add_paragraph()


def add_code(doc, lines):
    """Bloc de code : police à chasse fixe sur fond gris clair, une ligne Word par ligne de code."""
    par = doc.add_paragraph()
    fmt = par.paragraph_format
    fmt.left_indent = Cm(0.3)
    fmt.space_after = Pt(8)
    shade(par._p.get_or_add_pPr(), "F2F2F2")
    for i, line in enumerate(lines):
        run = par.add_run(line)
        run.font.name, run.font.size = "Consolas", Pt(8.5)
        run._r.get_or_add_rPr().get_or_add_rFonts().set(qn("w:cs"), "Consolas")
        if i < len(lines) - 1:
            run.add_break(WD_BREAK.LINE)


def add_field(par, instr, placeholder):
    def run_with(*elements):
        run = par.add_run()
        for el in elements:
            run._r.append(el)

    begin, sep, end = (OxmlElement("w:fldChar") for _ in range(3))
    begin.set(qn("w:fldCharType"), "begin")
    sep.set(qn("w:fldCharType"), "separate")
    end.set(qn("w:fldCharType"), "end")
    code = OxmlElement("w:instrText")
    code.set(qn("xml:space"), "preserve")
    code.text = instr
    text = OxmlElement("w:t")
    text.text = placeholder
    run_with(begin)
    run_with(code)
    run_with(sep)
    run_with(text)
    run_with(end)


def render(doc, md):
    lines = md.split("\n")
    buf = []

    def flush():
        if buf:
            text = " ".join(buf)
            par = doc.add_paragraph()
            par.paragraph_format.keep_with_next = text.endswith(":")
            add_inline(par, text)
            buf.clear()

    i = 0
    while i < len(lines):
        line, s = lines[i], lines[i].strip()
        i += 1
        if not s:
            flush()
        elif s.startswith("```"):
            flush()
            code = []
            while i < len(lines) and not lines[i].strip().startswith("```"):
                code.append(lines[i].rstrip())
                i += 1
            i += 1
            add_code(doc, code)
        elif s.startswith("#"):
            flush()
            level = len(s) - len(s.lstrip("#"))
            doc.add_heading(plain(s[level:].strip()), level - 1)
        elif s.startswith("|"):
            flush()
            rows = [s]
            while i < len(lines) and lines[i].strip().startswith("|"):
                rows.append(lines[i].strip())
                i += 1
            add_table(doc, [[c.strip() for c in r.strip("|").split("|")] for r in rows])
        elif re.match(r"^\s*- ", line):
            flush()
            indent = len(line) - len(line.lstrip())
            par = doc.add_paragraph(style="List Bullet 2" if indent >= 2 else "List Bullet")
            add_inline(par, s[2:])
        else:
            buf.append(s)
    flush()


def style_document(doc):
    sec = doc.sections[0]
    sec.page_width, sec.page_height = Cm(21), Cm(29.7)
    sec.left_margin = sec.right_margin = sec.top_margin = sec.bottom_margin = Cm(2)

    normal = doc.styles["Normal"]
    normal.font.name, normal.font.size = "Arial", Pt(10.5)
    normal.paragraph_format.space_after = Pt(6)
    lang = OxmlElement("w:lang")
    lang.set(qn("w:val"), "fr-FR")
    normal.element.get_or_add_rPr().append(lang)
    for name, size in (("Title", 28), ("Subtitle", 13), ("Heading 1", 16), ("Heading 2", 13), ("Heading 3", 11.5)):
        style = doc.styles[name]
        fonts = style.element.get_or_add_rPr().get_or_add_rFonts()
        for attr in ("w:asciiTheme", "w:hAnsiTheme", "w:eastAsiaTheme", "w:cstheme"):
            fonts.attrib.pop(qn(attr), None)
        style.font.name, style.font.size = "Arial", Pt(size)
        style.font.color.rgb = INDIGO
        style.font.bold = name != "Subtitle"
        style.font.italic = False


def build():
    md = SRC.read_text(encoding="utf-8")
    title, body = md.split("\n", 1)
    title = title.lstrip("# ").strip()
    # La première phrase porte la date du relevé : elle sert de sous-titre.
    date = re.search(r"État au ([^,]+),", body)

    doc = Document()
    style_document(doc)
    doc.core_properties.title = title
    doc.core_properties.language = "fr-FR"
    footer = doc.sections[0].footer.paragraphs[0]
    footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
    footer.add_run(f"{title} · page ").font.size = Pt(8.5)
    add_field(footer, "PAGE", "1")

    doc.add_paragraph(title, style="Title")
    if date:
        doc.add_paragraph(f"Duel Bénin · état au {date.group(1)}", style="Subtitle")
    toc_title = doc.add_paragraph().add_run("Sommaire")  # pas un titre : il ne doit pas entrer au sommaire
    toc_title.bold, toc_title.font.size, toc_title.font.color.rgb = True, Pt(16), INDIGO
    add_field(doc.add_paragraph(), 'TOC \\o "1-2" \\h \\z \\u',
              "Sommaire à mettre à jour : clic droit, Mettre à jour les champs.")
    doc.add_paragraph().add_run().add_break(WD_BREAK.PAGE)

    render(doc, body)
    doc.save(OUT)
    print(OUT)


build()

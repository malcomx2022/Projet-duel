"""Refait les guides Word (un .docx par profil) à partir des guides Markdown et de leurs captures.

Usage : python docs/guide-utilisateurs/word/generer.py   (exige python-docx : pip install python-docx)
Ne gère que le Markdown utilisé par ces guides : titres, paragraphes, listes,
tableaux (texte ou captures), images seules, gras, code, liens, « --- ».
Le sommaire se remplit à l'ouverture dans Word : clic droit, Mettre à jour les champs.
"""
import re
import struct
from pathlib import Path

from docx import Document
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_BREAK
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor

OUT = Path(__file__).resolve().parent  # docs/guide-utilisateurs/word
SRC = OUT.parent  # docs/guide-utilisateurs : les .md, README.md et captures/
INDIGO = RGBColor(0x23, 0x21, 0x5C)
GREY = RGBColor(0x55, 0x55, 0x55)
TEXT_W, MAX_H = 17.0, 15.0  # cm : A4, marges de 2 cm ; MAX_H borne les captures de téléphone
SLICE_H = 20.0  # cm : une capture d'administration plus haute est coupée en tranches
DATE = "17 décembre 2026"

GUIDES = {  # fichier : annexes tirées de README.md
    "joueur": ["Comment les captures ont été faites"],
    "administrateur": ["Qui voit quoi dans l'administration", "Comment les captures ont été faites"],
    "valideur": ["Qui voit quoi dans l'administration", "Comment les captures ont été faites"],
    "commercial": ["Qui voit quoi dans l'administration", "Comment les captures ont été faites"],
    "support": ["Qui voit quoi dans l'administration", "Comment les captures ont été faites"],
}

IMAGE = re.compile(r"^!\[([^\]]*)\]\(([^)]+)\)$")
INLINE = re.compile(r"(\*\*.+?\*\*|`[^`]+`|\[[^\]]+\]\([^)]+\))")
LINK = re.compile(r"\[([^\]]+)\]\(([^)]+)\)")


def png_size(path):
    with open(path, "rb") as f:
        return struct.unpack(">II", f.read(24)[16:24])


def fitted_width(path, max_w, max_h=MAX_H):
    w, h = png_size(path)
    width = max_w
    if width * h / w > max_h:
        width = max_h * w / h
    return Cm(width)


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


def add_picture(par, path, alt, width, height=None, crop=None):
    shape = par.add_run().add_picture(str(path), width=width, height=height)
    shape._inline.docPr.set("descr", alt)
    if crop:  # (haut, bas) en fractions : Word n'affiche que la bande restante
        rect = OxmlElement("a:srcRect")
        rect.set("t", str(round(crop[0] * 100000)))
        rect.set("b", str(round(crop[1] * 100000)))
        blip = shape._inline.xpath(".//a:blip")[0]
        blip.addnext(rect)


def add_screen(doc, path, alt):
    """Capture seule, centrée ; une page d'administration très haute part en tranches."""
    w, h = png_size(path)
    full_h = TEXT_W * h / w
    slices = int(full_h // SLICE_H) + 1 if w >= 1000 and full_h > SLICE_H else 1
    for i in range(slices):
        par = doc.add_paragraph()
        par.alignment = WD_ALIGN_PARAGRAPH.CENTER
        par.paragraph_format.keep_with_next = True
        if slices == 1:
            add_picture(par, path, alt, fitted_width(path, TEXT_W))
        else:
            add_picture(par, path, f"{alt} ({i + 1}/{slices})", Cm(TEXT_W), Cm(full_h / slices),
                        (i / slices, (slices - i - 1) / slices))
            par.paragraph_format.page_break_before = i > 0


def caption(doc, text):
    cap = doc.add_paragraph()
    cap.alignment = WD_ALIGN_PARAGRAPH.CENTER
    run = cap.add_run(text)
    run.italic, run.font.size, run.font.color.rgb = True, Pt(9), GREY


def shade(cell, fill):
    shd = OxmlElement("w:shd")
    shd.set(qn("w:val"), "clear")
    shd.set(qn("w:color"), "auto")
    shd.set(qn("w:fill"), fill)
    cell._tc.get_or_add_tcPr().append(shd)


def add_table(doc, rows):
    header, sep, body = rows[0], rows[1], rows[2:]
    align = [WD_ALIGN_PARAGRAPH.CENTER if c.startswith(":") and c.endswith(":") else None for c in sep]
    all_rows = [header] + body
    images = [IMAGE.match(c) for r in body for c in r if IMAGE.match(c)]
    has_image = bool(images)
    n = len(header)
    if has_image and any(png_size(SRC / m.group(2))[0] > png_size(SRC / m.group(2))[1] for m in images):
        # Captures d'administration (paysage) : côte à côte elles deviennent illisibles, on les empile.
        for r in body:
            for title, text in zip(header, r):
                if IMAGE.match(text):
                    doc.add_heading(plain(title), 3)
                    alt, rel = IMAGE.match(text).groups()
                    add_screen(doc, SRC / rel, alt)
                    caption(doc, alt)
        return
    if has_image:
        widths = [TEXT_W / n] * n
    else:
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
            image = IMAGE.match(text)
            if image:
                par.alignment = WD_ALIGN_PARAGRAPH.CENTER
                path = SRC / image.group(2)
                add_picture(par, path, image.group(1), fitted_width(path, widths[c] - 0.4))
            else:
                if align[c] or has_image:
                    par.alignment = WD_ALIGN_PARAGRAPH.CENTER
                add_inline(par, text, bold=(r == 0), size=9.5)
            if r == 0:
                shade(cell, "F5EFE0")
                par.paragraph_format.keep_with_next = True  # l'en-tête suit sa première ligne
    doc.add_paragraph()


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


def page_break(doc):
    doc.add_paragraph().add_run().add_break(WD_BREAK.PAGE)


def render(doc, md):
    lines = md.split("\n")
    buf = []

    def flush():
        if buf:
            text = " ".join(buf)
            par = doc.add_paragraph()
            par.paragraph_format.keep_with_next = text.endswith(":")  # annonce une liste ou un tableau
            add_inline(par, text)
            buf.clear()

    i = 0
    while i < len(lines):
        line, s = lines[i], lines[i].strip()
        i += 1
        if not s:
            flush()
        elif s.startswith("#"):
            flush()
            level = len(s) - len(s.lstrip("#"))
            doc.add_heading(plain(s[level:].strip()), level - 1)
        elif s == "---":
            flush()
            page_break(doc)
        elif s.startswith("|"):
            flush()
            rows = [s]
            while i < len(lines) and lines[i].strip().startswith("|"):
                rows.append(lines[i].strip())
                i += 1
            add_table(doc, [[c.strip() for c in r.strip("|").split("|")] for r in rows])
        elif IMAGE.match(s):
            flush()
            alt, rel = IMAGE.match(s).groups()
            add_screen(doc, SRC / rel, alt)
            caption(doc, alt)
        elif re.match(r"^\s*- ", line):
            flush()
            indent = len(line) - len(line.lstrip())
            par = doc.add_paragraph(style="List Bullet 2" if indent >= 2 else "List Bullet")
            add_inline(par, s[2:])
        elif re.match(r"^\s*\d+\. ", line):
            flush()
            number, text = s.split(" ", 1)
            par = doc.add_paragraph()
            fmt = par.paragraph_format
            fmt.left_indent, fmt.first_line_indent = Cm(0.9), Cm(-0.6)
            fmt.tab_stops.add_tab_stop(Cm(0.9))
            par.add_run(number + "\t")
            add_inline(par, text)
        else:
            buf.append(s)
    flush()


def readme_section(readme, title):
    match = re.search(rf"^## {re.escape(title)}\n(.*?)(?=^## |\Z)", readme, re.S | re.M)
    body = re.sub(r"^Les captures sont rangées dans .*$", "", match.group(1), flags=re.M)
    return body.strip()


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


def build(name, readme):
    md = (SRC / f"{name}.md").read_text(encoding="utf-8")
    md = re.sub(r"\s*\[Retour à l'index\]\(README\.md\)", "", md)
    md = md.replace("l'[index](README.md#qui-voit-quoi-dans-ladministration)", "l'annexe A")
    title, body = md.split("\n", 1)
    title = title.lstrip("# ").strip()

    doc = Document()
    style_document(doc)
    doc.core_properties.title = f"Duel Bénin · {title}"
    doc.core_properties.language = "fr-FR"
    footer = doc.sections[0].footer.paragraphs[0]
    footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
    footer.add_run(f"Duel Bénin · {title} · page ").font.size = Pt(8.5)
    add_field(footer, "PAGE", "1")

    doc.add_paragraph(title, style="Title")
    doc.add_paragraph(f"Duel Bénin · version du {DATE}", style="Subtitle")
    note = doc.add_paragraph()
    run = note.add_run("Les captures montrent les vrais écrans, avec des données fictives : "
                       "joueurs, sponsors, commerces et paiements sont inventés.")
    run.italic, run.font.color.rgb = True, GREY
    toc_title = doc.add_paragraph().add_run("Sommaire")  # pas un titre : il ne doit pas entrer au sommaire
    toc_title.bold, toc_title.font.size, toc_title.font.color.rgb = True, Pt(16), INDIGO
    add_field(doc.add_paragraph(), 'TOC \\o "1-2" \\h \\z \\u',
              "Sommaire à mettre à jour : clic droit, Mettre à jour les champs.")
    page_break(doc)

    render(doc, body)
    for letter, section in zip("AB", GUIDES[name]):
        page_break(doc)
        label = f"Annexe {letter}" if len(GUIDES[name]) > 1 else "Annexe"
        doc.add_heading(f"{label} : {section}", 1)
        render(doc, readme_section(readme, section))

    OUT.mkdir(parents=True, exist_ok=True)
    doc.save(OUT / f"guide-{name}.docx")
    print(OUT / f"guide-{name}.docx")


readme = (SRC / "README.md").read_text(encoding="utf-8")
for guide in GUIDES:
    build(guide, readme)

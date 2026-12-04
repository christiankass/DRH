"""Produit la version PDF du guide : python3 pdf.py <fr|en> <sortie.pdf> (nécessite markdown et playwright)."""
import sys, pathlib, subprocess, tempfile, re, unicodedata
import markdown

lang, out = sys.argv[1], pathlib.Path(sys.argv[2]).resolve()
root = pathlib.Path(__file__).resolve().parent.parent
src = root / ("fr/guide-utilisateur.md" if lang == "fr" else "en/user-guide.md")
text = src.read_text(encoding="utf-8")
text = re.sub(r"^\[(English version|Version française)\]\([^)]*\)\n", "", text, flags=re.M)

def slug(value, sep):  # ancres au format GitHub
    value = value.strip().lower()
    value = re.sub(r"[^\w\- ]", "", value)
    return value.replace(" ", "-")

html = markdown.markdown(text, extensions=["tables", "toc"], extension_configs={"toc": {"slugify": slug}})
html = html.replace('src="../captures/', f'src="{(root / "captures").as_uri()}/')
html = re.sub(r"<p><img ([^>]*)></p>", r'<figure><img \1></figure>', html)
css = """
@page { size: A4; margin: 16mm 14mm; }
body { font-family: 'Inter', 'DejaVu Sans', Arial, sans-serif; font-size: 10.5pt; line-height: 1.45; color: #1f2937; }
h1 { color: #0b5cad; font-size: 24pt; margin-top: 0; }
h2 { color: #0b5cad; font-size: 16pt; border-bottom: 2px solid #dbe4f0; padding-bottom: 3pt; page-break-before: always; }
h2:first-of-type { page-break-before: avoid; }
h3 { font-size: 12pt; margin-top: 14pt; }
figure { margin: 8pt 0 14pt; page-break-inside: avoid; }
figure { text-align: center; } figure img { max-width: 100%; max-height: 225mm; border: 1px solid #d1d5db; border-radius: 4px; }
blockquote { background: #eef4fb; border-left: 4px solid #0b5cad; margin: 8pt 0; padding: 6pt 10pt; }
table { border-collapse: collapse; width: 100%; } td, th { border: 1px solid #d1d5db; padding: 4pt 6pt; text-align: left; }
code { background: #f3f4f6; padding: 0 3px; border-radius: 3px; font-size: 9.5pt; }
a { color: #0b5cad; text-decoration: none; }
"""
title = "SIGRH · Guide utilisateur" if lang == "fr" else "SIGRH · User guide"
doc = f"<!DOCTYPE html><html lang='{lang}'><head><meta charset='utf-8'><title>{title}</title><style>{css}</style></head><body>{html}</body></html>"
with tempfile.NamedTemporaryFile("w", suffix=".html", delete=False, encoding="utf-8") as f:
    f.write(doc)
js = f"""
const {{ chromium }} = require('playwright');
(async () => {{ const b = await chromium.launch(); const p = await b.newPage();
  await p.goto('file://{f.name}', {{ waitUntil: 'networkidle' }});
  await p.pdf({{ path: '{out}', format: 'A4', printBackground: true, displayHeaderFooter: true,
    headerTemplate: '<span></span>',
    footerTemplate: '<div style="font-size:8px;width:100%;text-align:center;color:#6b7280">{title} · <span class="pageNumber"></span>/<span class="totalPages"></span></div>',
    margin: {{ top: '14mm', bottom: '16mm', left: '14mm', right: '14mm' }} }});
  await b.close(); }})();
"""
subprocess.run(["node", "-e", js], check=True)
print(out)

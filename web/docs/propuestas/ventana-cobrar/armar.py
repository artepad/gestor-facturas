"""Arma maqueta.html con las variables de los temas y los estilos REALES de Reportes y sugerencias.
Uso: py docs/propuestas/ventana-cobrar/armar.py   (no modifica nada del sistema)"""
import re
from pathlib import Path
AQUI = Path(__file__).parent; ASSETS = AQUI.parents[2] / "assets"
temas = (ASSETS / "pos-temas.css").read_text(encoding="utf-8")
sin = re.sub(r"/\*.*?\*/", "", temas, flags=re.S)
bloques = [":root { --azul: #1565c0; --azul-osc: #0d47a1; --rojo: #dc3545; --verde-ok: #27ae60; }"]
for sel in (r":root", r'body\[data-tema="oscuro"\]', r'body\[data-tema="alta_visibilidad"\]'):
    m = re.search(r"(?:^|\})\s*(" + sel + r"[^{}]*\{[^}]*--[^}]*\})", sin)
    assert m, sel
    bloques.append(re.sub(r"\n\s*\n+", "\n", m.group(1)))
rep = (ASSETS / "reportes.css").read_text(encoding="utf-8")
rep = rep[:rep.index("/* ---------- Administrador")]
html = (AQUI / "maqueta.src.html").read_text(encoding="utf-8")
html = html.replace("/*@@TEMAS*/", "\n".join(bloques)).replace("/*@@REPORTES*/", rep)
(AQUI / "maqueta.html").write_text(html, encoding="utf-8", newline="\n")
print("maqueta.html", len(html))

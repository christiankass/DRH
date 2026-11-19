#!/usr/bin/env python3
"""Génère le dictionnaire de données et le MLD à partir d'une base où le schéma est chargé.

Usage : python3 database/scripts/generate_docs.py <nom_base>
Écrit docs/database/02-dictionnaire-de-donnees.md et docs/database/03-mld.md.
La source de vérité reste le SQL (database/schema/*.sql) et ses COMMENT.
"""
import json
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parents[2]
DB = sys.argv[1] if len(sys.argv) > 1 else "sigrh_schema_test"

DEFAULT_COMMENTS = {
    "id": "Identifiant technique (UUID).",
    "organization_id": "Institution propriétaire de la ligne (isolation multi-organisations, RLS).",
    "created_at": "Date de création.",
    "updated_at": "Date de dernière modification.",
    "deleted_at": "Suppression logique (archivage) ; NULL = actif.",
    "created_by": "Utilisateur auteur de la création.",
    "updated_by": "Utilisateur auteur de la dernière modification.",
    "approved_by": "Utilisateur ayant validé.",
    "approved_at": "Date de validation.",
    "code": "Code court unique (dans l'institution).",
    "name": "Libellé bilingue {fr, en}.",
    "title": "Intitulé bilingue {fr, en}.",
    "status": "Statut (valeurs contrôlées, traduites par l'interface).",
    "employee_id": "Dossier agent concerné.",
    "valid_from": "Début de validité.",
    "valid_to": "Fin de validité (NULL = en vigueur).",
    "start_date": "Date de début.",
    "end_date": "Date de fin (NULL = en cours).",
}

QUERY = r"""
WITH t AS (
  SELECT c.oid, c.relname, c.relkind, obj_description(c.oid, 'pg_class') AS comment, c.relrowsecurity AS rls
  FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
  WHERE n.nspname = 'public' AND c.relkind IN ('r', 'v')
)
SELECT json_agg(json_build_object(
  'name', t.relname, 'kind', t.relkind, 'comment', t.comment, 'rls', t.rls,
  'columns', (SELECT json_agg(json_build_object(
        'name', a.attname,
        'type', format_type(a.atttypid, a.atttypmod),
        'notnull', a.attnotnull,
        'default', pg_get_expr(d.adbin, d.adrelid),
        'comment', col_description(t.oid, a.attnum)) ORDER BY a.attnum)
     FROM pg_attribute a LEFT JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum
     WHERE a.attrelid = t.oid AND a.attnum > 0 AND NOT a.attisdropped),
  'constraints', (SELECT json_agg(json_build_object(
        'name', co.conname, 'type', co.contype, 'def', pg_get_constraintdef(co.oid),
        'cols', (SELECT json_agg(att.attname ORDER BY k.ord) FROM unnest(co.conkey) WITH ORDINALITY k(attnum, ord)
                 JOIN pg_attribute att ON att.attrelid = co.conrelid AND att.attnum = k.attnum),
        'ref', co.confrelid::regclass::text) ORDER BY co.contype, co.conname)
     FROM pg_constraint co WHERE co.conrelid = t.oid),
  'indexes', (SELECT json_agg(pg_get_indexdef(i.indexrelid) ORDER BY i.indexrelid)
     FROM pg_index i WHERE i.indrelid = t.oid AND NOT i.indisprimary
       AND NOT EXISTS (SELECT 1 FROM pg_constraint co WHERE co.conindid = i.indexrelid)),
  'triggers', (SELECT json_agg(tg.tgname ORDER BY tg.tgname) FROM pg_trigger tg
     WHERE tg.tgrelid = t.oid AND NOT tg.tgisinternal),
  'policies', (SELECT json_agg(p.polname ORDER BY p.polname) FROM pg_policy p WHERE p.polrelid = t.oid)
) ORDER BY t.relname) FROM t;
"""


def load():
    out = subprocess.run(["psql", "-X", "-At", "-d", DB, "-c", QUERY], check=True,
                         capture_output=True, text=True).stdout
    return {o["name"]: o for o in json.loads(out)}


def modules():
    """Ordre et regroupement des tables selon les fichiers SQL."""
    result = []
    for f in sorted((ROOT / "database/schema").glob("*.sql")):
        text = f.read_text(encoding="utf-8")
        title = re.search(r"^-- \d+ - (.+)$", text, re.M)
        names = re.findall(r"^CREATE (?:TABLE|VIEW) (\w+)", text, re.M)
        if names:
            result.append((title.group(1).strip() if title else f.stem, names))
    return result


def clean_sql(s):
    s = re.sub(r"::(character varying|text\[\]|text|bpchar|jsonb|numeric|date|uuid\[\])", "", s)
    for _ in range(3):
        s = re.sub(r"\(+(\w+)\)* = ANY \(+ARRAY\[([^\]]*)\]\)+", r"(\1 IN (\2))", s)
    return s


def md(s):
    return (s or "").replace("|", "\\|").replace("\n", " ")


def short_type(t):
    return (t.replace("character varying", "varchar").replace("timestamp with time zone", "timestamptz")
             .replace("character(", "char(").replace("time without time zone", "time"))


def keys_of(tbl):
    pk, fks, uniques = [], {}, []
    for c in tbl["constraints"] or []:
        if c["type"] == "p":
            pk = c["cols"]
        elif c["type"] == "f":
            for col in c["cols"]:
                if col != "organization_id" or len(c["cols"]) == 1:
                    fks.setdefault(col, c["ref"])
        elif c["type"] == "u":
            uniques.append(c["cols"])
    return pk, fks, uniques


def dictionary(db, mods):
    n_tables = sum(1 for o in db.values() if o["kind"] == "r")
    n_cols = sum(len(o["columns"]) for o in db.values() if o["kind"] == "r")
    lines = ["# Dictionnaire de données SIGRH", "",
             "> Fichier GÉNÉRÉ par `database/scripts/generate_docs.py` à partir du schéma PostgreSQL",
             "> (`database/schema/*.sql`) et de ses commentaires. Ne pas modifier à la main.", "",
             f"{n_tables} tables, {n_cols} colonnes. Légende : **PK** clé primaire, **FK** clé étrangère,",
             "**NN** obligatoire. Les types `i18n_text` sont des objets JSON `{\"fr\": \"…\", \"en\": \"…\"}`.",
             "Une table marquée 🔒 est protégée par la Row Level Security (isolation par institution).", ""]
    lines += ["## Sommaire", ""]
    for title, names in mods:
        lines.append(f"- **{title}** : " + ", ".join(f"[`{n}`](#{n})" for n in names))
    lines.append("")
    for title, names in mods:
        lines += [f"## {title}", ""]
        for n in names:
            o = db[n]
            pk, fks, uniques = keys_of(o)
            kind = "Vue" if o["kind"] == "v" else "Table"
            lock = " 🔒" if o["rls"] else ""
            lines += [f"### {n}", "", f"*{kind}{lock}* — {md(o['comment'])}", "",
                      "| Colonne | Type | Clé | NN | Défaut | Description |",
                      "|---|---|---|---|---|---|"]
            for c in o["columns"]:
                key = []
                if c["name"] in pk:
                    key.append("PK")
                if c["name"] in fks:
                    key.append(f"FK → `{fks[c['name']]}`")
                comment = c["comment"] or DEFAULT_COMMENTS.get(c["name"], "")
                default = re.sub(r"::(character varying|text|jsonb|bpchar|numeric|date|locale_code|currency_code)", "",
                                 (c["default"] or "").replace("gen_random_uuid()", "uuid auto"))
                lines.append(f"| `{c['name']}` | {short_type(c['type'])} | {' '.join(key)} | "
                             f"{'oui' if c['notnull'] else ''} | {md(default)} | {md(comment)} |")
            extra = []
            for c in o["constraints"] or []:
                if c["type"] == "u":
                    extra.append(f"- Unicité : `{md(c['def'])}`")
                elif c["type"] == "c":
                    extra.append(f"- Contrôle : `{md(clean_sql(c['def']))}`")
                elif c["type"] == "x":
                    extra.append(f"- Exclusion (pas de chevauchement) : `{md(clean_sql(c['def']))}`")
            for i in o["indexes"] or []:
                extra.append(f"- Index : `{md(re.sub(r' USING btree', '', i.split(' ON public.')[0] + ' ON ' + i.split(' ON public.')[1]))}`"
                             if " ON public." in i else f"- Index : `{md(i)}`")
            if o["triggers"]:
                extra.append("- Déclencheurs : " + ", ".join(f"`{t}`" for t in o["triggers"]))
            if o["policies"]:
                extra.append("- Politiques RLS : " + ", ".join(f"`{p}`" for p in o["policies"]))
            if extra:
                lines += ["", "<details><summary>Contraintes, index et déclencheurs</summary>", ""] + extra + ["", "</details>"]
            lines.append("")
    return "\n".join(lines) + "\n"


def mld(db, mods):
    lines = ["# Modèle logique de données (MLD) SIGRH", "",
             "> Fichier GÉNÉRÉ par `database/scripts/generate_docs.py`. Ne pas modifier à la main.", "",
             "Notation : `TABLE (`<u>clé primaire</u>`, #clé_étrangère → table, attribut, …)`.",
             "Pour lisibilité, `organization_id` n'est rappelé qu'une fois : toutes les clés étrangères",
             "internes à une institution sont **composites** `(organization_id, xxx_id)`, ce qui garantit",
             "qu'une ligne ne référence jamais une ligne d'une autre institution.", ""]
    for title, names in mods:
        lines += [f"## {title}", ""]
        for n in names:
            o = db[n]
            if o["kind"] != "r":
                continue
            pk, fks, uniques = keys_of(o)
            parts = []
            for c in o["columns"]:
                name = c["name"]
                if name in pk:
                    parts.append(f"<u>{name}</u>")
                elif name in fks:
                    parts.append(f"#{name} → {fks[name]}")
                else:
                    parts.append(name)
            lines.append(f"- **{n}** ({', '.join(parts)})")
            alt = [u for u in uniques if u != ["organization_id", "id"]]
            if alt:
                lines.append("  - Clés candidates : " + " ; ".join("(" + ", ".join(u) + ")" for u in alt))
        lines.append("")
    return "\n".join(lines) + "\n"


def main():
    db, mods = load(), modules()
    out = ROOT / "docs/database"
    (out / "02-dictionnaire-de-donnees.md").write_text(dictionary(db, mods), encoding="utf-8")
    (out / "03-mld.md").write_text(mld(db, mods), encoding="utf-8")
    print(f"{sum(1 for o in db.values() if o['kind'] == 'r')} tables, "
          f"{sum(1 for o in db.values() if o['kind'] == 'v')} vues documentées.")


if __name__ == "__main__":
    main()

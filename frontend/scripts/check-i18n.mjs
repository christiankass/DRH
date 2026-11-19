// Vérifie que toutes les langues ont exactement les mêmes clés de traduction.
import { readFileSync, readdirSync } from "node:fs";
import { join } from "node:path";

const dir = new URL("../src/messages/", import.meta.url).pathname;
const flatten = (o, p = "") =>
  Object.entries(o).flatMap(([k, v]) => (v && typeof v === "object" ? flatten(v, `${p}${k}.`) : [`${p}${k}`]));

const files = readdirSync(dir).filter((f) => f.endsWith(".json"));
const keys = Object.fromEntries(files.map((f) => [f, new Set(flatten(JSON.parse(readFileSync(join(dir, f), "utf8"))))]));
let ok = true;
for (const a of files)
  for (const b of files)
    for (const k of keys[a])
      if (!keys[b].has(k)) {
        console.error(`Clé « ${k} » présente dans ${a} mais absente de ${b}`);
        ok = false;
      }
if (!ok) process.exit(1);
console.log(`Traductions cohérentes : ${files.join(", ")} (${keys[files[0]].size} clés)`);

"""Petit client de l'API SIGRH pour charger les données d'exemple du guide."""
import json, os, sys, requests

API = os.environ.get("SIGRH_API", "http://localhost:8000/api/v1")
PASSWORD = os.environ.get("DEMO_PASSWORD", "Sigrh-Demo-2026!")
INSP = "0193a000-0000-7000-8000-00000000000a"
ERRORS = []


class Client:
    def __init__(self, email, org=INSP):
        self.email, self.org = email, org
        r = requests.post(f"{API}/auth/login", json={"email": email, "password": PASSWORD},
                          headers={"Accept": "application/json"})
        r.raise_for_status()
        self.token = r.json()["data"]["token"]

    def h(self):
        return {"Authorization": f"Bearer {self.token}", "Accept": "application/json",
                "X-Organization-Id": self.org, "Accept-Language": "fr"}

    def call(self, method, path, body=None, files=None, quiet=False):
        url = f"{API}/{path.lstrip('/')}"
        if files:
            r = requests.request(method, url, data=body, files=files, headers=self.h())
        else:
            r = requests.request(method, url, json=body, headers=self.h())
        if r.status_code >= 400:
            msg = f"{self.email} {method} {path} -> {r.status_code} {r.text[:400]}"
            if not quiet:
                print("  ! " + msg, file=sys.stderr)
            ERRORS.append(msg)
            return None
        if not r.content:
            return {}
        data = r.json()
        return data.get("data", data) if isinstance(data, dict) else data

    def post(self, path, body=None, **kw):
        return self.call("POST", path, body or {}, **kw)

    def patch(self, path, body):
        return self.call("PATCH", path, body)

    def get(self, path):
        return self.call("GET", path)

    def find(self, path, key, value):
        """Élément existant d'une liste (idempotence)."""
        data = self.get(f"{path}{'&' if '?' in path else '?'}per_page=200") or []
        for item in data if isinstance(data, list) else []:
            if item.get(key) == value:
                return item
        return None

    def ensure(self, path, key, body):
        return self.find(path, key, body[key]) or self.post(path, body)


_CLIENTS = {}


def as_user(email):
    """Une seule connexion par compte (limite de tentatives de connexion)."""
    if email not in _CLIENTS:
        _CLIENTS[email] = Client(email)
    return _CLIENTS[email]


def t(fr, en):
    return {"fr": fr, "en": en}

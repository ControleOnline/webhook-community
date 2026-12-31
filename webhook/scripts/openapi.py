#!/usr/bin/env python3
"""Gera webhook/public/openapi.json. Editar as rotas aqui e rodar de novo."""
import json
import pathlib

RESP = {
    "401": {"description": "assinatura inválida"},
    "413": {"description": "corpo acima de 1 MB"},
    "503": {"description": "não gravou; reenviar"},
}


def post(summary, ok="200", params=()):
    op = {"summary": summary, "requestBody": {"required": True, "content": {"application/json": {"schema": {"type": "object"}}}},
          "responses": {ok: {"description": "gravado no Firebase"}, **RESP}}
    if params:
        op["parameters"] = [{"name": p, "in": "path", "required": True, "schema": {"type": "string"}} for p in params]
    return {"post": op}


def meta(summary):
    item = post(summary)
    item["get"] = {"summary": "Handshake da Meta (hub.mode, hub.verify_token, hub.challenge).",
                   "responses": {"200": {"description": "devolve hub.challenge"}, "403": {"description": "token errado"}}}
    return item


# Caminho curto (principal) -> caminho antigo, ainda aceito.
ROUTES = [
    ("/ifood", "/webhook/ifood", post("Eventos do iFood.", "202")),
    ("/99food", "/webhook/99food", post("Eventos do 99Food.")),
    ("/mercadolivre", "/oauth/mercadolivre/notifications", post("Notificações do Mercado Livre.")),
    ("/{appDomain}/mercadolivre", "/{appDomain}/oauth/mercadolivre/notifications",
     post("Notificações do Mercado Livre por domínio do app.", params=("appDomain",))),
    ("/uber", "/webhook/uber", post("Eventos do Uber.")),
    ("/whatsapp", "/webhook/whatsapp", meta("Mensagens do WhatsApp (gateway).")),
    ("/whatsapp-cloud", "/webhook/whatsapp-cloud", meta("Mensagens da WhatsApp Cloud API (Meta).")),
    ("/github", "/webhook/github", post("Eventos do GitHub.")),
    ("/asaas/return/{id}", "/webhook/asaas/return/{id}", post("Retorno de cobrança do Asaas.", "202", params=("id",))),
    ("/clicksign", "/webhook/clicksign", post("Eventos do Clicksign.")),
    ("/transcription", "/webhook/transcription", post("Retorno das transcrições de áudio (api-whisper, header x-whisper-token).")),
]


def legacy(short, item):
    return {verb: {**op, "summary": f"Caminho antigo de {short}.", "deprecated": True} for verb, op in item.items()}


paths = {short: item for short, _, item in ROUTES}
paths.update({old: legacy(short, item) for short, old, item in ROUTES})
paths["/github/webhook"] = legacy("/github", post("Eventos do GitHub."))
paths["/oauth/github/notifications"] = legacy("/github", post("Notificações do GitHub."))

spec = {"openapi": "3.1.0", "info": {"title": "Controle Online — Webhooks", "version": "1.0.0",
        "description": "Recebe os webhooks dos provedores, grava no Firebase e responde. O processamento é feito pelo worker, pela API."},
        "servers": [{"url": "https://webhook.controleonline.com"}], "paths": paths}

(pathlib.Path(__file__).resolve().parent.parent / "public" / "openapi.json").write_text(
    json.dumps(spec, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")

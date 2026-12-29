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


paths = {
    "/health": {"get": {"summary": "Saúde do receptor.", "responses": {"200": {"description": "no ar"}, "503": {"description": "receptor desligado"}}}},
    "/webhook/ifood": post("Eventos do iFood.", "202"),
    "/webhook/99food": post("Eventos do 99Food."),
    "/oauth/mercadolivre/notifications": post("Notificações do Mercado Livre."),
    "/{appDomain}/oauth/mercadolivre/notifications": post("Notificações do Mercado Livre por domínio do app.", params=("appDomain",)),
    "/webhook/uber": post("Eventos do Uber."),
    "/webhook/whatsapp": meta("Mensagens do WhatsApp (gateway)."),
    "/webhook/whatsapp-cloud": meta("Mensagens da WhatsApp Cloud API (Meta)."),
    "/webhook/github": post("Eventos do GitHub."),
    "/github/webhook": post("Eventos do GitHub (caminho alternativo)."),
    "/oauth/github/notifications": post("Notificações do GitHub."),
    "/webhook/asaas/return/{id}": post("Retorno de cobrança do Asaas.", "202", params=("id",)),
    "/webhook/clicksign": post("Eventos do Clicksign."),
}

spec = {"openapi": "3.1.0", "info": {"title": "Controle Online — Webhooks", "version": "1.0.0",
        "description": "Recebe os webhooks dos provedores, grava no Firebase e responde. O processamento é feito pelo worker, pela API."},
        "servers": [{"url": "https://webhook.controleonline.com"}], "paths": paths}

(pathlib.Path(__file__).resolve().parent.parent / "public" / "openapi.json").write_text(
    json.dumps(spec, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")

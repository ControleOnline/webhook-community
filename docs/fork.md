# webhook-community: fork da api-community para webhook.controleonline.com

Fork real (GitHub) de `ControleOnline/api-community`. Só recebe webhook, grava no Firebase
(um projeto do Firebase por integração, `webhooks/{provedor}/events/{id}`) e mostra a documentação na raiz.
O processamento é do worker, pela API (`POST /webhook/internal/v1/batch`).

## O que existe no repositório

| Caminho | O que é |
|---|---|
| `webhook/` | o serviço: `composer.json`, front controller, documentação, testes, scripts |
| `.github/workflows/sync-upstream.yml`, `webhook-ci.yml`, `webhook-deploy.yml`, `webhook-key.yml` | sync, CI, deploy e rotação da chave do `webhook-writer` (OIDC) |
| `docs/fork.md`, `LICENSE` | este arquivo e a licença |

Nada mais. O código, os módulos (`composer.json` da raiz), a configuração e os workflows da api-community
foram removidos. A lista fechada é `KEEP` em `webhook/scripts/sync-upstream.sh`: o sync remove o resto
depois de cada merge e `webhook/scripts/test.sh` falha se aparecer arquivo fora dela. Arquivo novo do fork
precisa entrar na lista.

## Rotas expostas

O host só atende a lista de `webhook/public/routes.php` (`php webhook/scripts/routes.php` mostra): os
webhooks, a raiz, `/docs` e `/openapi.json`. Qualquer outro caminho responde 404 antes de chegar ao
receptor. O fork não sobe Symfony (não há `debug:router`); o CI compara a lista, a documentação e as
respostas HTTP e falha se aparecer rota a mais, inclusive depois do sync.

O padrão é `https://webhook.controleonline.com/{provedor}` (`/ifood`, `/whatsapp-cloud`, `/asaas/return/{id}`,
`/mercadolivre`…). Os caminhos `/webhook/*` e `/oauth/*` seguem aceitos; `webhook/public/aliases.php` leva a URL
curta ao caminho que o receptor grava e o worker repete na API.

## Módulos

`webhook/composer.json`: PHP >= 8.1 com `curl`, `json`, `mbstring` e `openssl`. Sem pacotes, sem banco.

- Receptor: fonte única em `api-platform-integration/webhook-receiver/`, baixado no commit de
  `webhook/receiver.ref` (`sh webhook/scripts/fetch-receiver.sh`). Mudança no receptor é feita lá.
  `controleonline/integration` não entra por Composer porque traria `common`, `mcp`, Doctrine e banco.
- Documentação: `webhook/public/openapi.json` (gerado por `webhook/scripts/openapi.py`) renderizada em PHP.
  Sem Symfony nem API Platform: para listar rotas fixas eles só trariam `vendor/`, PHP 8.5 e mais
  pontos de falha num serviço que não pode parar. O CI falha se uma rota atendida não estiver documentada.

## Atualização automática

`sync-upstream.yml` (de hora em hora e manual) roda `webhook/scripts/sync-upstream.sh`:
merge da api-community (dev→dev, master→master), atualiza `receiver.ref` quando o receptor muda na master
da integração, roda os testes e só então faz push. Conflito vira PR a partir de `automation/sync-<branch>`.

Commits da api-community que mexem em `.github/workflows` não passam com o token padrão do Actions:
nesse caso o job falha e é preciso o segredo `SYNC_TOKEN` (token com Contents, Pull requests e Workflows
só neste repositório). O workflow agendado usa o script da `master` para as duas branches.

## Publicação na Locaweb (site webhook.controleonline.com, PHP)

Layout no site: `public_html/` (só `index.php` e `.htaccess`), e **fora do docroot** `webhook/`,
`webhook-receiver/`, `config.php`, `secrets/`, `spool/`. Se não der para gravar acima do docroot, parar.

1. Painel: PHP 8.1 ou mais novo com `curl`, `openssl`, `mbstring`; `mod_rewrite`; certificado do host.
2. Repositório → Settings → Secrets and variables → Actions:
   segredos `WEBHOOK_DEPLOY_HOST`, `WEBHOOK_DEPLOY_USER`, `WEBHOOK_DEPLOY_PASSWORD`;
   variáveis `WEBHOOK_DEPLOY_PROTOCOL` (`ftps` ou `sftp`), `WEBHOOK_DEPLOY_HOME` (pasta acima de
   `public_html`) e, depois do DNS, `WEBHOOK_PUBLIC_URL`.
3. Actions → "Deploy webhook (Locaweb)" → Run workflow na `master`.
4. No servidor, uma vez: copiar `config.example.php` para `config.php` (chmod 600) e preencher;
   `secrets/webhook-writer.json` (conta de serviço só com "Cloud Datastore User", chmod 600);
   `WHATSAPP_CLOUD_VERIFY_TOKEN` igual ao da API; começar com `WEBHOOK_RECEIVER_ENABLED = '0'`.
5. Cron de 1 minuto: `php <home>/webhook-receiver/bin/drain-spool.php`.
6. Testar pela URL temporária: `/` mostra a documentação; com `ENABLED=1`, um `POST`
   em `/webhook/github` responde sem `"spooled"` e o documento aparece no Firestore; `spool/` vazio.
7. Virada de DNS e ordem completa: `api-platform-integration/docs/technical/webhook-deploy-locaweb.md`, seção 6.
   Voltar atrás: apontar o DNS de volta para o proxy no VPS.

As rotas `/health`, `/webhook/health/ifood`, `/webhook/health/99food`, `/webhook/N8N` e
`/integrations/trello/webhook` não existem aqui (404): conferir quem usa antes da virada.

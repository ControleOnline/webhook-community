# webhook-community: fork da api-community para webhook.controleonline.com

Fork real (GitHub) de `ControleOnline/api-community`: a mesma base Symfony + API Platform, com **só** o módulo do
receptor de webhooks. Recebe o webhook, grava no Firebase e responde na hora; o processamento é do worker, pela API.

## O que existe no repositório

| Caminho | O que é |
|---|---|
| `bin/console`, `config/bootstrap.php`, `public/index.php`, `LICENSE` | herdados da api-community (o sync traz as mudanças) |
| `composer.json`, `composer.lock`, `.env`, `config/`, `src/`, `public/.htaccess` | do fork: só os pacotes, bundles e rotas do webhook |
| `webhook/` | testes, scripts (sync, pacote) e a chave de transição do docroot (`webhook/deploy/index.php`) |
| `.github/workflows/sync-upstream.yml`, `webhook-*.yml` | sync, CI, deploy, configuração e aviso de fila parada |

A lista fechada é `KEEP` em `webhook/scripts/sync-upstream.sh`; `webhook/scripts/test.sh` falha se aparecer arquivo
fora dela. Arquivo novo do fork precisa entrar na lista.

## Módulos

- `controleonline/integration` (com `common` e `mcp`, que ele exige): o receptor é a pasta `webhook-receiver/` do
  pacote, carregada pelo `autoload.files` do `composer.json`. Nada é copiado: mudança no receptor é feita na
  api-platform-integration e chega aqui pela versão do pacote.
- Bundles (`config/bundles.php`): FrameworkBundle, TwigBundle (página do `/docs`) e ApiPlatformBundle. Sem Doctrine,
  sem banco, sem segurança, sem os recursos da API: os pacotes dos módulos ficam em `vendor/`, mas nenhum serviço,
  entidade ou rota deles é carregado.

## Rotas

- `/` e `/docs` (e `/docs.jsonopenapi`, `/docs.jsonld`): API Platform, igual à api-community.
- Webhooks: `config/routes/webhook.php`, a partir da lista de `src/Webhook/Routes.php`. O padrão é
  `https://webhook.controleonline.com/{provedor}` (`/ifood`, `/whatsapp-cloud`, `/asaas/return/{id}`, `/mercadolivre`…).
  Os caminhos `/webhook/*` e `/oauth/*` seguem atendidos, mas não aparecem na documentação.
  `Routes::canonical()` leva a URL curta ao caminho que o receptor grava e o worker repete na API.
- Qualquer outro caminho: 404.

A documentação pública (`src/OpenApi/WebhookDocumentation.php`) diz só qual endereço cada provedor usa. Não pode
descrever onde ou como o evento é guardado, conferido ou limitado; `webhook/tests/webhook_test.php` falha se isso
aparecer.

## Testes

`sh webhook/scripts/test.sh` (CI, deploy e sync): sobe o kernel de verdade e confere que cada rota responde
exatamente o que o módulo do receptor responde para o caminho canônico (status, corpo e cabeçalhos), o KEEPALIVE do
iFood, o handshake do WhatsApp, o caminho gravado, `/` e `/docs` do API Platform, a documentação sem detalhes
internos e o 404 do resto. `webhook/tests/switch_test.php` confere a chave de transição por HTTP.

## Atualização automática

`sync-upstream.yml` (de hora em hora e manual) roda `webhook/scripts/sync-upstream.sh`: merge da api-community
(dev→dev, master→master). Os arquivos herdados recebem as mudanças; os do fork ficam como estão e o que a
api-community acrescentar é removido. As versões de `controleonline/integration`, `common` e `mcp` passam a ser as
da api-community (`composer update` só desses pacotes). Roda os testes e só então faz push. Conflito em arquivo
herdado vira PR a partir de `automation/sync-<branch>`.

Commits da api-community que mexem em `.github/workflows` não passam com o token padrão do Actions: nesse caso o job
falha e é preciso o segredo `SYNC_TOKEN`. O workflow agendado usa o script da `master` para as duas branches.

## Publicação na Locaweb (site webhook.controleonline.com, PHP 8.5)

Layout no site: `public_html/` (só `index.php`, `.htaccess` e `bundles/` da página de documentação) e, **fora do
docroot**, `webhook-app/` (o app com `vendor/`), `config.php`, `secrets/` e `spool/`.

1. Actions → "Deploy webhook (Locaweb)" → Run workflow na `master`. Sobe `webhook-app/` primeiro e troca
   `public_html/index.php` por último.
2. `public_html/index.php` é a chave de transição (`webhook/deploy/index.php`): `/`, `/docs` e caminhos desconhecidos
   vão para o app; um provedor só vai para o app quando está em `WEBHOOK_APP_PROVIDERS` do `config.php`. Os outros
   continuam no receptor anterior (`<home>/webhook`).
3. Um provedor por vez: Actions → "Configure webhook receiver" com `app_providers` (ex.: `ifood`, depois
   `ifood,99food`…, por fim `*`). Antes de cada passo, `spool/` vazio. Depois, conferir um evento real do provedor
   no Firebase. Voltar atrás: `app_providers` = `none`.
4. Cron de 1 minuto: enquanto houver provedor no receptor anterior, `php <home>/webhook-receiver/bin/drain-spool.php`.
   Com `*`, trocar por `php <home>/webhook-app/bin/console webhook:spool:drain`. Os dois leem o mesmo `spool/` e o mesmo
   id de documento, então podem rodar juntos.
5. Com `*` no ar e o spool vazio: apagar `<home>/webhook` e `<home>/webhook-receiver` e deixar em
   `webhook/deploy/index.php` só o último `require`.

Configuração (`config.php`, chmod 600, gerado por "Configure webhook receiver"): as chaves de
`webhook-receiver/src/bootstrap.php` do pacote, mais `WEBHOOK_APP_PROVIDERS`. O app lê primeiro o ambiente real e
depois esse arquivo (`WEBHOOK_RECEIVER_CONFIG` muda o caminho).

Mudança de comportamento ao passar um provedor para o app: o pacote `controleonline/integration` 1.0.165-rc.2 já traz
#492/#494, então GitHub e Clicksign sem `WEBHOOK_SECRET_GITHUB`/`WEBHOOK_SECRET_CLICKSIGN` respondem 503 (o receptor
anterior, fixado em `27567b4`, aceitava). Configurar os dois segredos antes de mover esses provedores.

As rotas `/health`, `/webhook/health/ifood`, `/webhook/N8N` e `/integrations/trello/webhook` não existem aqui (404).

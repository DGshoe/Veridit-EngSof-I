# Veridit

Projeto de **Engenharia de Software I** da UFBA, semestre 2026.2.

Sistema web para registrar conteúdo de sites como prova (captura de imagem e vídeo, relatório PDF e pacote ZIP).
Arquitetura **Service-Based (SBA)**: Identity, Commerce, Evidence e Notification, cada um com seu banco (ADR-012).

Este é o **monorepo** do projeto: backend e front-end no mesmo repositório, em pastas separadas.

| Pasta | O que é | Dev | Produção local |
|---|---|---|---|
| [`backend/identity/`](backend/identity/README.md) | Identity Service (Laravel): cadastro, login/JWT, recuperação de senha, usuários e organizações (REQ01–04, ADR-013) | :8000 | :8080 |
| [`backend/commerce/`](backend/commerce/README.md) | Commerce Service (Laravel): pacotes, compra, PIX/Mercado Pago, saldo e transferências (REQ05–07) | :8001 | :8081 |
| [`backend/notification/`](backend/notification/README.md) | Notification Service (Laravel): e-mails disparados por eventos, fila, novas tentativas e DLQ | :8002 | :8082 |
| `backend/evidence/` | Evidence Service (Node.js): captura de imagem/vídeo, relatório PDF, ZIP, registros e compartilhamento (REQ08–15, ADR-014) | :3003 | — |
| [`frontend/`](frontend/) | Front-end (Preact + Vite) | :5173 | — |
| [`docs/`](docs/) | Documentação da equipe: ADRs e mockups das telas | | |
| `docker/postgres/` | Script que cria os 4 bancos (identity, commerce, evidence, notification) | | |
| `docker-compose.yml` · `docker-compose.prod.yml` | Orquestração do dev e da produção local | | |
| [`deploy/`](deploy/) | Deploy automático com `git push production main` | | |

**Comunicação entre serviços.** O front chama Identity, Commerce e Evidence com o JWT do usuário. Os outros
serviços verificam o JWT com a **chave pública** do Identity. O Commerce e o Evidence consultam o Identity (`/me` e o
vínculo atual com a organização em `/internal/organizations/…`). O Evidence debita e estorna créditos no Commerce
(`/internal/credits/…`). Identity, Commerce e Evidence publicam eventos no Notification (outbox →
`POST /internal/events`), que envia os e-mails. Nenhum serviço acessa o banco de outro.

**Organizações (ADR-013/014).** Escritórios com nome, **CNPJ** (obrigatório e único), proprietário, administradores
e membros (convite com aceite). A organização **não tem saldo próprio**: cada membro compra para a própria carteira e
pode **transferir** créditos para outro membro. Uma captura pode ser **pessoal** ou **compartilhada com a
organização**: todos os membros ativos veem e baixam o registro; o autor ou um proprietário/administrador muda o
compartilhamento.

## Sumário

1. [Pré-requisitos](#1-pré-requisitos)
2. [Instalação passo a passo (desenvolvimento)](#2-instalação-passo-a-passo-desenvolvimento)
3. [Uso no dia a dia](#3-uso-no-dia-a-dia)
4. [Acesso externo (ngrok)](#4-acesso-externo-ngrok)
5. [Problemas comuns](#5-problemas-comuns)
6. [Produção local e deploy com `git push`](#6-produção-local-e-deploy-com-git-push)
7. [URLs](#7-urls)
8. [Variáveis de ambiente](#8-variáveis-de-ambiente)
9. [Testes](#9-testes)

---

## 1. Pré-requisitos

| Ferramenta | Versão | Para quê |
|---|---|---|
| **Docker Desktop** (com Docker Compose v2) | atual | Identity, Commerce, Notification, os 4 bancos, Redis, MinIO e Mailpit. Precisa estar **aberto** antes de qualquer comando |
| **Git** | atual | Clonar o repositório. No Windows, use o **Git Bash** para os comandos deste guia |
| **Node.js** | **22.2 ou superior** | Evidence Service e front-end |

Não é preciso instalar PHP, Composer, PostgreSQL nem Redis na máquina: tudo isso roda nos containers.

Confira as versões:

```bash
docker --version
docker compose version
git --version
node -v          # precisa ser v22.2.0 ou maior
```

**Portas usadas** (todas só em `127.0.0.1`). Feche o que estiver usando alguma delas antes de começar:

| Porta | Serviço |
|---|---|
| 8000, 8001, 8002 | APIs do Identity, Commerce e Notification |
| 3003 | API do Evidence |
| 5173 | Front-end |
| 5432, 5433, 5434, 5435 | Bancos identity, commerce, evidence e notification |
| 6379 | Redis (fila das capturas) |
| 9000, 9001 | MinIO (arquivos das capturas) e o console dele |
| 1025, 8025 | Mailpit (SMTP e interface web) |

---

## 2. Instalação passo a passo (desenvolvimento)

Siga os passos **na ordem**. Todos os comandos rodam na **raiz do repositório**, salvo quando indicado.

### Passo 1 — Clonar o repositório

```bash
git clone https://github.com/DGshoe/Veridit-EngSof-I.git veridit
cd veridit
```

### Passo 2 — Criar os arquivos de ambiente

São seis arquivos. Nenhum deles vai para o Git.

```bash
cp .env.example .env
cp backend/identity/.env.example     backend/identity/.env
cp backend/commerce/.env.example     backend/commerce/.env
cp backend/notification/.env.example backend/notification/.env
cp backend/evidence/.env.example     backend/evidence/.env
cp frontend/.env.example             frontend/.env.local
```

### Passo 3 — Senhas dos bancos

No `.env` da **raiz**, troque todos os valores `troque-*` por senhas suas:

```dotenv
POSTGRES_ADMIN_PASSWORD=...
IDENTITY_DB_PASSWORD=...
COMMERCE_DB_PASSWORD=...
EVIDENCE_DB_PASSWORD=...
NOTIFICATION_DB_PASSWORD=...
```

Depois copie **cada senha só para o serviço dono dela** (ADR-012: um serviço nunca conhece a senha de outro banco):

| Arquivo | Variável | Valor |
|---|---|---|
| `backend/identity/.env` | `DB_PASSWORD` | `IDENTITY_DB_PASSWORD` da raiz |
| `backend/commerce/.env` | `DB_PASSWORD` | `COMMERCE_DB_PASSWORD` da raiz |
| `backend/notification/.env` | `DB_PASSWORD` | `NOTIFICATION_DB_PASSWORD` da raiz |
| `backend/evidence/.env` | `DB_PASSWORD` | `EVIDENCE_DB_PASSWORD` da raiz |

> As senhas só são aplicadas quando o banco é criado, na **primeira** subida. Se precisar trocá-las depois,
> veja [Problemas comuns](#5-problemas-comuns).

### Passo 4 — Administrador inicial

Em `backend/identity/.env`:

```dotenv
ADMIN_NAME="Administrador"
ADMIN_EMAIL=admin@veridit.local
ADMIN_PASSWORD=...        # mínimo 8 caracteres, com letras e números
ADMIN_CPF=...             # um CPF válido (com ou sem máscara)
```

### Passo 5 — Tokens entre serviços

Os serviços se autenticam entre si com tokens no cabeçalho `X-Service-Token`. Gere **cinco** tokens diferentes,
rodando o comando abaixo uma vez para cada um:

```bash
node -e "console.log(require('crypto').randomBytes(32).toString('hex'))"
```

Cada token vai, **com o mesmo valor**, em todos os arquivos da sua linha:

| Token | Para quê | Onde colocar |
|---|---|---|
| **A** | Commerce e Evidence consultam o Identity (vínculo com a organização) | `backend/identity/.env` → `IDENTITY_SERVICE_TOKEN`<br>`backend/commerce/.env` → `IDENTITY_SERVICE_TOKEN`<br>`backend/evidence/.env` → `IDENTITY_SERVICE_TOKEN` |
| **B** | Evidence debita e estorna créditos no Commerce | `backend/commerce/.env` → `COMMERCE_SERVICE_TOKEN`<br>`backend/evidence/.env` → `COMMERCE_SERVICE_TOKEN` |
| **C** | Commerce publica eventos de compra no Notification | `backend/commerce/.env` → `NOTIFICATION_SERVICE_TOKEN`<br>`backend/notification/.env` → `NOTIFICATION_SERVICE_TOKEN` |
| **D** | Identity publica eventos de organização no Notification | `backend/identity/.env` → `NOTIFICATION_SERVICE_TOKEN`<br>`backend/notification/.env` → `NOTIFICATION_IDENTITY_TOKEN` |
| **E** | Evidence publica eventos de captura no Notification | `backend/evidence/.env` → `NOTIFICATION_SERVICE_TOKEN`<br>`backend/notification/.env` → `NOTIFICATION_EVIDENCE_TOKEN` |

Gere mais um valor para `PAYMENTS_SIMULATOR_WEBHOOK_SECRET` em `backend/commerce/.env` (simulador de pagamento
usado em dev).

> Atenção: `NOTIFICATION_SERVICE_TOKEN` existe em três arquivos com **valores diferentes** (tokens C, D e E).
> Um token errado não quebra a tela, mas os e-mails ficam parados no outbox.

### Passo 6 — Subir os containers

```bash
docker compose up -d --build
docker compose ps
```

A primeira vez demora alguns minutos (download e build das imagens). No fim, todos os serviços devem aparecer como
`running` e os bancos como `healthy`.

### Passo 7 — Configurar o Identity

```bash
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan jwt:keys
docker compose exec app php artisan migrate --seed
```

`jwt:keys` cria o par de chaves do JWT e grava as duas em `backend/identity/.env`. `migrate --seed` cria as tabelas
e o administrador do passo 4.

### Passo 8 — Entregar a chave pública do JWT

Abra `backend/identity/.env` e copie o valor **inteiro** de `JWT_PUBLIC_KEY` (uma linha que começa com `base64:`).
Cole o mesmo valor em:

| Arquivo | Variável |
|---|---|
| `backend/commerce/.env` | `IDENTITY_JWT_PUBLIC_KEY` |
| `backend/evidence/.env` | `JWT_PUBLIC_KEY` |

Copie **só a pública**. A `JWT_PRIVATE_KEY` nunca sai do Identity.

### Passo 9 — Configurar o Commerce

```bash
docker compose exec commerce-app composer install
docker compose exec commerce-app php artisan key:generate
docker compose exec commerce-app php artisan migrate --seed
docker compose restart commerce-queue commerce-scheduler
```

O seed cria os pacotes de créditos. O `restart` faz os workers lerem o `.env` já completo.
Pagamento real com Mercado Pago é opcional: veja o [README do Commerce](backend/commerce/README.md).

### Passo 10 — Configurar o Notification

```bash
docker compose exec notification-app composer install
docker compose exec notification-app php artisan key:generate
docker compose exec notification-app php artisan migrate
docker compose restart notification-queue queue scheduler
```

Em dev, os e-mails **não saem da máquina**: o Mailpit captura todos em http://localhost:8025.

### Passo 11 — Instalar e iniciar o Evidence

O Evidence roda **fora do Docker**, com o Node da máquina. Ele usa o banco `evidence`, o Redis e o MinIO dos
containers.

```bash
cd backend/evidence
npm ci                                   # dependências
npx playwright install chromium          # navegador usado nas capturas (no Linux: --with-deps)
npx sequelize-cli db:migrate             # tabelas do banco evidence
```

O Evidence tem **dois processos**, que precisam ficar abertos ao mesmo tempo, cada um no seu terminal:

```bash
# Terminal 1 — API (http://localhost:3003)
cd backend/evidence
npm start

# Terminal 2 — worker: tira as capturas, gera PDF e ZIP e publica os eventos
cd backend/evidence
npm run worker:capture
```

A API deve mostrar `Evidence rodando na porta 3003` e o worker, `Capture Worker started.`. Sem o worker, as capturas
ficam paradas em "Pendente". O bucket do MinIO é criado sozinho na primeira captura.

### Passo 12 — Instalar e iniciar o front-end

Em um terceiro terminal:

```bash
cd frontend
npm ci
npm run dev                              # http://localhost:5173
```

O `frontend/.env.local` copiado no passo 2 já aponta para as APIs de dev (8000, 8001 e 3003).

### Passo 13 — Conferir a instalação

1. As quatro APIs respondem:
   - http://localhost:8000/api/v1/health
   - http://localhost:8001/api/v1/health
   - http://localhost:8002/api/v1/health
   - http://localhost:3003/health
2. Abra http://localhost:5173 e entre com o administrador do passo 4, ou cadastre um usuário.
3. Em **Comprar créditos**, compre um pacote com o **simulador de pagamento** e confira o saldo.
4. Em **Nova captura**, capture um site público, como `https://example.com`. Em poucos segundos o registro aparece
   como **Concluído**, com prévia, relatório PDF e pacote `.zip`.
5. Em http://localhost:8025 (Mailpit) aparecem os e-mails de compra aprovada e de captura concluída.

Se todos os passos funcionaram, a instalação está completa.

---

## 3. Uso no dia a dia

```bash
docker compose up -d                                  # backend (containers)
cd backend/evidence && npm start                      # terminal 1: API do Evidence
cd backend/evidence && npm run worker:capture         # terminal 2: worker do Evidence
cd frontend && npm run dev                            # terminal 3: front-end

docker compose ps                                     # status
docker compose logs -f commerce-app notification-queue  # logs
docker compose down                                   # parar (os dados ficam nos volumes)
```

Depois de um `git pull` que traga migrations novas:

```bash
docker compose exec app php artisan migrate
docker compose exec commerce-app php artisan migrate
docker compose exec notification-app php artisan migrate
cd backend/evidence && npm ci && npx sequelize-cli db:migrate
cd frontend && npm ci
```

Detalhes de cada serviço: [Identity](backend/identity/README.md) · [Commerce](backend/commerce/README.md) ·
[Notification](backend/notification/README.md).

---

## 4. Acesso externo (ngrok)

O Vite tem um **proxy** que junta o front e as APIs num endereço só (`/identity/...` → :8000,
`/commerce/...` → :8001, `/evidence/...` → :3003, `/storage/...` → MinIO :9000). Assim, um único
túnel expõe o sistema inteiro:

```bash
# frontend/.env.local
VITE_API_URL=/identity/api/v1
VITE_COMMERCE_API_URL=/commerce/api/v1
VITE_EVIDENCE_API_URL=/evidence/api

# backend/evidence/.env (links de download/prévia pelo túnel)
STORAGE_PUBLIC_URL=/storage
```

Reinicie o front e a API do Evidence e abra o túnel:

```bash
ngrok http --url=<seu-dominio>.ngrok-free.dev 5173
```

- Webhook do Mercado Pago: `https://<seu-dominio>/commerce/api/v1/webhooks/mercadopago` (no `.env` do Commerce e no painel do MP).
- Para expor a produção local, use `VITE_PROXY_IDENTITY=http://localhost:8080` e `VITE_PROXY_COMMERCE=http://localhost:8081`.
- O link é público: desligue o túnel quando não estiver usando. O dev tem `APP_DEBUG=true`.

---

## 5. Problemas comuns

| Sintoma | Causa provável | Solução |
|---|---|---|
| `docker compose up` falha com "port is already allocated" | Outra aplicação usa a porta (comum: 6379 de outro Redis, 5432 de um Postgres local) | Pare a outra aplicação. Para o Redis, dá para usar outra porta: mapeie em um `docker-compose.override.yml` e ajuste `REDIS_PORT` em `backend/evidence/.env` |
| Erro de senha ao conectar no banco | A senha do `.env` do serviço difere da raiz, ou foi trocada depois da primeira subida | Confira o passo 3. Para recriar os bancos com as senhas novas: `docker compose down -v` (**apaga todos os dados de dev**) e refaça a partir do passo 6 |
| Login funciona, mas créditos ou capturas respondem "Token inválido ou expirado" | Chave pública do JWT ausente ou diferente no Commerce ou no Evidence | Refaça o passo 8 e reinicie a API do Evidence e `commerce-queue` |
| API do Evidence não sobe: `JWT_PUBLIC_KEY is not configured` | Passo 8 não feito no Evidence | Preencha `JWT_PUBLIC_KEY` em `backend/evidence/.env` |
| Captura recusada com 503 ("verificar seus créditos" ou "dados de cadastro") | Token B errado ou Commerce/Identity fora do ar | Confira o passo 5 e os `/health` |
| Captura fica em "Pendente" para sempre | Worker do Evidence parado ou Redis fora do ar | Inicie `npm run worker:capture` e confira `docker compose ps redis` |
| Worker falha com "Executable doesn't exist" | Navegador do Playwright não instalado | `cd backend/evidence && npx playwright install chromium` |
| "Este endereço é local ou de rede interna" ao capturar | Por segurança, só sites públicos podem ser capturados | Use o endereço público do site (`https://...`), nunca `localhost` ou IP interno |
| Transferência de créditos ou registros da organização respondem 503 | Token A ausente ou diferente | Confira o passo 5 nos três arquivos |
| E-mails não aparecem no Mailpit | Token C, D ou E errado, ou worker do Notification parado | Confira o passo 5 e `docker compose ps notification-queue`. Os eventos ficam no outbox e são reenviados sozinhos depois de corrigir |
| Pagamento pelo simulador não credita | `PAYMENTS_SIMULATOR_WEBHOOK_SECRET` vazio | Preencha (passo 5) e rode `docker compose restart commerce-queue` |

---

## 6. Produção local e deploy com `git push`

A "produção" roda na própria máquina, com containers, redes e volumes **separados** do dev (projeto `veridit_prod`).
O código fica **dentro** das imagens, sem volume.

> A produção local ainda cobre **Identity, Commerce e Notification**. O Evidence e o front-end não estão no
> `docker-compose.prod.yml`: para usá-los com a produção, rode-os como no dev, apontando para as portas 8080–8082.

```
repositório de trabalho ──git push production main──▶ C:\veridit\producao.git (bare)
                                                          │ hook post-receive
                                                          ▼
                                               C:\veridit\producao-app\  (código + .env.production)
                                                          │ docker compose -p veridit_prod
                                                          ▼
                               Identity :8080 · Commerce :8081 · Notification :8082
```

### 6.1 Configuração (uma única vez)

No **Git Bash**, na raiz do repositório:

```bash
bash deploy/setup-production.sh            # padrão: /c/veridit  (= C:\veridit)
```

O script cria o repositório `producao.git` com o hook, os arquivos de ambiente da produção com **segredos
aleatórios** (diferentes do dev) e o remote `production`:

| Arquivo em `producao-app/` | Conteúdo |
|---|---|
| `.env.production` | Senhas dos 4 bancos (orquestração) |
| `backend/identity/.env.production` | Identity: `APP_KEY`, par de chaves do JWT, senha do **seu** banco, admin, `IDENTITY_SERVICE_TOKEN` e token do Notification |
| `backend/commerce/.env.production` | Commerce: só a **chave pública** do JWT, senha do **seu** banco, credenciais de pagamento, tokens do Notification e do Identity |
| `backend/notification/.env.production` | Notification: `APP_KEY`, senha do **seu** banco, um token por produtor (`NOTIFICATION_SERVICE_TOKEN` → Commerce, `NOTIFICATION_IDENTITY_TOKEN` → Identity) |

Pode ser executado de novo: reinstala o hook, **não** troca segredos existentes e acrescenta os que faltarem
(ex.: os tokens das organizações numa produção antiga). Também migra uma produção
do layout antigo (um `.env.production` único), guardando um backup.

### 6.2 Publicar

```bash
git push production main
```

| Passo | O que faz |
|---|---|
| 1 | Roda os testes do **Identity, do Commerce e do Notification** numa cópia temporária do commit. **Se algum falhar, o deploy é cancelado** e a produção segue na versão anterior |
| 2 | Atualiza o código em `producao-app/` (os `.env.production` são preservados) |
| 3 | Build das imagens de produção |
| 4 | Sobe ou recria os containers |
| 5 | Migrations, seed (admin só no 1º deploy; pacotes a cada deploy), Swagger e cache; reinicia os workers e o Nginx |
| 6 | Verifica o `/health` das três APIs |

### 6.3 Operar a produção

```bash
cd /c/veridit/producao-app
P="docker compose -p veridit_prod -f docker-compose.prod.yml --env-file .env.production"
$P ps
$P logs -f app commerce-app notification-app
$P exec notification-app php artisan notifications:retry   # e-mails que falharam (DLQ)
$P down                   # parar (os dados ficam nos volumes veridit_prod_*)
```

> Localmente tudo roda em HTTP. Em produção real seria obrigatório HTTPS (ADR-001).

---

## 7. URLs

| O quê | Dev | Produção local |
|---|---|---|
| Front-end | http://localhost:5173 | — |
| Identity API / Swagger | http://localhost:8000/api/v1 · `/api/documentation` | http://localhost:8080/api/v1 · `/api/documentation` |
| Commerce API / Swagger | http://localhost:8001/api/v1 · `/api/documentation` | http://localhost:8081/api/v1 · `/api/documentation` |
| Notification API / Swagger | http://localhost:8002/api/v1 · `/api/documentation` | http://localhost:8082/api/v1 · `/api/documentation` |
| Evidence API | http://localhost:3003/api · `/health` | — |
| MinIO (console dos arquivos) | http://localhost:9001 | — |
| Mailpit | http://localhost:8025 | http://localhost:8026 |

---

## 8. Variáveis de ambiente

Cada projeto tem seus próprios arquivos; os reais **nunca** vão para o Git (só os `*.example`).

| Arquivo (dev) | Modelo | Usado por |
|---|---|---|
| `.env` | [.env.example](.env.example) | Docker Compose: senhas dos 4 bancos |
| `backend/identity/.env` | [modelo](backend/identity/.env.example) | Identity ([variáveis](backend/identity/README.md#6-variáveis-de-ambiente)) |
| `backend/commerce/.env` | [modelo](backend/commerce/.env.example) | Commerce |
| `backend/notification/.env` | [modelo](backend/notification/.env.example) | Notification ([variáveis](backend/notification/README.md#variáveis-de-ambiente)) |
| `backend/evidence/.env` | [modelo](backend/evidence/.env.example) | Evidence: banco, Redis, MinIO, chave pública do JWT, tokens e duração do vídeo |
| `frontend/.env.local` | [modelo](frontend/.env.example) | Front-end: `VITE_API_URL`, `VITE_COMMERCE_API_URL`, `VITE_EVIDENCE_API_URL` |

Pela ADR-012, cada serviço conhece **só a senha do próprio banco**. As senhas de todos os bancos ficam apenas
no `.env` da raiz, que só o Docker Compose lê.

---

## 9. Testes

```bash
docker compose exec app php artisan test               # Identity
docker compose exec commerce-app php artisan test      # Commerce
docker compose exec notification-app php artisan test  # Notification
cd backend/evidence && npm test                        # Evidence
cd frontend && npm run build                           # front-end (compilação)
```

Os testes do backend usam SQLite em memória (Laravel) ou só funções puras (Evidence) e nunca acessam serviços
externos reais. Rode os quatro antes de cada commit que mexe no backend.

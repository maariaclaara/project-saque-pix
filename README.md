## 💸 Saque PIX – Plataforma de Conta Digital

- Projeto Técnico – PHP Hyperf 3 + MySQL 8 + Docker + Mailhog

- Este projeto implementa uma plataforma simples de saque via PIX, suportando:

- Saque imediato

- Saque agendado com regras de negócio

- Envio de email após saque (via Mailhog)

- Processamento de agendamentos via cron dedicado

- Arquitetura escalável, organizada, testável e dockerizada


## 🚀 Tecnologias utilizadas

- PHP 8.2 + Hyperf 3

- MySQL 8

- Docker + Docker Compose

- Mailhog (envio de e-mail fake)

- PSR-4, PSR-12

- Hyperf ORM / DBAL

- UUID

- Cron job (container dedicado)


## 🐳 Como subir o projeto
1. Subir o ambiente completo
docker compose up -d --build

2. Aplicar as migrations

- Entre no container da aplicação:

    docker exec -it saque-pix-app bash


- Execute:

    php bin/hyperf.php migrate


## 📨 Mailhog

- Acesse:

  http://localhost:8025


  Todos os e-mails enviados aparecem lá.


## 🧪 Testando a API

- A API inicia automaticamente no container app, porta 9501.

- Base URL:

  http://localhost:9501


## 📝 Endpoints
➤ Criar saque (imediato ou agendado)

- POST
/account/{accountId}/balance/withdraw

  Exemplo – saque imediato
  {
    "method": "PIX",
    "pix": {
      "type": "email",
      "key": "usuario@example.com"
    },
    "amount": 150.75,
    "schedule": null
  }

  Exemplo – saque agendado
  {
    "method": "PIX",
    "pix": {
      "type": "email",
      "key": "usuario@example.com"
    },
    "amount": 200.00,
    "schedule": "2026-01-01 15:00"
  }

➤ Consultar conta

  GET
  /account/{accountId}

➤ Consultar saldo

  GET
  /account/{accountId}/balance


## ⏰ Processamento de saques agendados

- O cron roda em um container separado:

  cron:
    entrypoint: ["php", "bin/hyperf.php", "withdraw:process-scheduled"]


- Ele executa automaticamente e processa saques:

  cujo horário scheduled_for já passou

  com scheduled = true

  e done = false

  Rodar o cron manualmente
  docker exec -it saque-pix-cron bash
  php bin/hyperf.php withdraw:process-scheduled


## 🔍 Regras de Negócio Implementadas
✔ Saque imediato

  - Deduz saldo imediatamente

  - Registra operação em:

  - account_withdraw

  - account_withdraw_pix

  - Envia email de confirmação

✔ Saque agendado

  - Não pode ser no passado

  - Não pode exceder 7 dias no futuro

  - Processado somente pelo cron

  0 Se faltar saldo:

    - done = true

    - error = true

    - error_reason = "insufficient_balance"

    - email de falha enviado

✔ Chaves PIX suportadas:

  - Apenas email (mas arquitetura preparada para outros tipos)

✔ Regras de saldo:

  - Saldo não pode ficar negativo

  - Saque acima do saldo → recusado

  - 🔐 Segurança e Concorrência

  - Uso de lockForUpdate() no débito do saldo

  - Operações financeiras em transação atômica

  - Prevenção de double spending


## 🧱 Arquitetura
app/
 ├─ Controller/
 │   ├─ AccountController.php
 │   └─ WithdrawController.php
 ├─ Service/
 │   ├─ AccountService.php
 │   ├─ WithdrawService.php
 │   └─ MailService.php
 ├─ Commands/
 │   └─ ProcessScheduledWithdrawCommand.php
 ├─ Models/
 │   ├─ Account.php
 │   ├─ AccountWithdraw.php
 │   └─ AccountWithdrawPix.php

- Pontos fortes:

  - Controllers → finos, só tratam requisições

  - Services → toda regra de negócio

  - Command → processamento isolado do cron

  - Logs estruturados

  - Migrations completas e indexadas


## 🧩 Migrations — Principais tabelas
- account

- id (uuid)

- name

- balance

- account_withdraw

- id (uuid)

- account_id

- amount

- scheduled

- scheduled_for

- done

- error

- error_reason

- account_withdraw_pix

- account_withdraw_id

- type

- key


## 📈 Observabilidade

- logs de sucesso/erro no processo de saque

- logs no cron

- logs no e-mail

- API com healthcheck configurado no Docker


## 📦 Docker

- Serviços:

  - app → API Hyperf

  - cron → processamento de agendados

  - mysql → banco persistente

  - mailhog → captura de email

  - Tudo roda com:

  - docker compose up -d


## 🧪 Testes 

- Teste unitário do WithdrawService

- Teste de integração do fluxo de saque

- Teste do cron usando database isolado

- Teste de e-mail com Mailhog API
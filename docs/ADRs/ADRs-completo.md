# Veridt — Registro consolidado de ADRs (ADR-001 a ADR-015)


## ADR-001: Segurança (Auth JWT/OAuth2 + RBAC + Criptografia)

### Contexto
- Requisitos REQ 01–04 envolvem autenticação/controle de acesso; dados sensíveis incluem CPF e OAB.
- Fluxos financeiros (REQ 05–07) exigem proteção de credenciais e dados de pagamento.

### Decisão
- Adotar autenticação baseada em JWT (ou OAuth2) com RBAC por perfil (advogado, usuário comum, empresa).
- Aplicar TLS em trânsito e cifrar segredos/senhas em repouso (hash com salt para senhas).
- Centralizar validação de tokens no Gateway/BFF e serviços validam escopos/roles.

### Alternativas Consideradas
- Sessões de servidor com cookies de sessão: simples, porém menos adequado para serviços independentes e escala horizontal.
- API Keys por usuário: não atende bem a cenários de login/logout/expiração curta e RBAC granular.

### Justificativa
- JWT/OAuth2 facilita autenticação stateless, simplifica escala do Gateway e integra com clientes web/mobile.
- RBAC cobre perfis distintos (D1) sem customizar lógica por serviço; TLS/cifras reduzem superfície de ataque.

### Consequências
- Positivas: melhor isolamento de credenciais, validação uniforme, suporte a expiração/renovação de tokens.
- Negativas: requer rotação de chaves/segredos e gestão de tokens com cuidado para revogação/expiração.

### Requisitos ou Restrições Relacionados
- REQ 01–04 (cadastro, login, logout, recuperação de senha); REQ 05–07 (compras/pagamentos); D1 (perfis de usuário).

---

## ADR-002: Confiabilidade em Fluxos Críticos (Pagamento e Captura)

### Contexto
- Fluxos de compra/pagamento (REQ 05–07) e captura/registro/relatório (REQ 08–15) são essenciais ao produto.
- Falhas parciais podem gerar cobrança sem crédito, ou captura sem registro/relatório.

### Decisão
- Adotar operações idempotentes e confirmação assíncrona via e-mail nos fluxos críticos.
- Persistência consistente por domínio/coorte (Commerce, Evidence) com orquestração leve entre serviços.
- Uso de filas/DLQ para reprocessar eventos de pagamento/notification e para geração de relatórios/zip.
- Padrão outbox/inbox para eventos assíncronos e idempotência em webhooks/endpoints sensíveis — ver ADR-011.

### Alternativas Consideradas
- Tratar fluxos de fim a fim de forma síncrona apenas: simplifica, porém aumenta risco de falha encadeada e indisponibilidade.
- Unir pagamentos e carteira em um único serviço: reduz hops, mas eleva acoplamento e risco de falhas cruzadas.

### Justificativa
- Idempotência + confirmação assíncrona reduzem duplicidade e garantem consistência mesmo com retries e webhooks.
- Domínios separados limitam blast radius; orquestração leve mantém rastreabilidade dos passos.

### Consequências
- Positivas: recuperação mais fácil de falhas, menor risco de inconsistência entre pagamento e créditos/captura; alinhado ao modelo híbrido de integração.
- Negativas: adiciona fila/monitoramento e necessidade de correlação de eventos para suporte.

### Requisitos ou Restrições Relacionados
- REQ 05–07 (comprar créditos, pagamento, confirmação por e-mail), REQ 08–15 (captura, registro, relatório, zip, notificações), D2 (pacotes de créditos).

---

## ADR-003: Modularização por Domínio (Service-Based Architecture)

### Contexto
- Domínios claros precisam manter coesão e evitar "microservice drift".
- Requisitos REQ 01–15 cobrem autenticação, pagamentos/créditos, captura/registro/relatório e notificações; o livro "Fundamentals of Software Architecture" recomenda poucos serviços por capacidade de negócio em SBA.
- Necessidade de evoluir partes do sistema sem impacto global, com contratos estáveis e governança simples.

### Decisão
- Adotar SBA com poucos serviços por capacidade de negócio, cada um englobando subdomínios relacionados:
  - Gateway/BFF — roteamento, auth/JWT, agregação de APIs.
  - Identity Service — Auth/Users (cadastro, login, roles, recuperação) — REQ 01–04.
  - Commerce Service — Packages (catálogo), Payments Adapter (PSP/PIX), Ledger/Wallet (saldo e lançamentos) — REQ 05–07.
  - Evidence Service — Capture, Registry, Report/Zip worker — REQ 08–15.
  - Notification Service — envio assíncrono de e-mails para eventos de pagamento/captura/relatório — REQ 07, 10, 11.
- Critério de granularidade: um serviço por capacidade de negócio; dividir apenas se surgirem tensões claras (escala, domínio ou propriedade de equipe) avaliadas via ADR.

### Alternativas Consideradas
- Monólito em camadas único: mais simples para começar, porém acoplamento maior e extração futura custosa.
- Microservices plenos: granularidade fina, mas complexidade operacional excessiva para o porte atual.
- Muitos serviços pequenos (por função técnica): eleva hops, observabilidade e coordenação, fugindo das recomendações de SBA.

### Justificativa
- Segue a orientação de SBA com poucos serviços coesos, reduzindo latência entre domínios afins (ex.: captura→registro→relatório; pagamentos→wallet).
- Facilita contratos claros e evolução independente (trocar PSP, mudar formatos de relatório) sem inflar a quantidade de serviços.
- Diminui custo operacional e de observabilidade frente a microservices granulares.

### Consequências
- Positivas: isolamento de falhas por capacidade, menos hops entre subdomínios relacionados, escala seletiva por serviço.
- Negativas: ainda exige contratos bem definidos e observabilidade por serviço; decisões de fatiamento futuras precisam de disciplina arquitetural.

### Requisitos ou Restrições Relacionados
- REQ 01–15; D1 (perfis), D2 (pacotes).

---

## ADR-004: Escalabilidade Seletiva por Serviço

### Contexto
- Cargas distintas: captura consome IO/CPU; pagamentos dependem de terceiros; notificações podem ter bursts; frontend/gateway exigem baixa latência.
- Necessidade de escalar partes críticas sem sobreprovisionar o todo, respeitando as coortes de serviço definidas em ADR-003.

### Decisão
- Permitir scale-out independente por coorte/serviço: Commerce (webhooks/payments, ledger), Evidence (captura/registry/report workers), Notification, Gateway/BFF.
- Usar balanceamento por serviço e filas para workloads intensivos (webhooks, relatório/zip, notificações).

### Alternativas Consideradas
- Escala uniforme (monólito): simples, mas ineficiente e limita isolamento de performance.
- Microservices granularizados: mais controle, porém eleva custo operacional para o estágio atual.

### Justificativa
- SBA já provê fronteiras; escalar seletivamente reduz custo e lida com picos específicos (captura, webhooks, ledger ou notificações) sem afetar outros domínios.

### Consequências
- Positivas: melhor uso de recursos, menor impacto de hotspots, preparação para crescimento.
- Negativas: requer observabilidade por serviço e automação de deploy/escala.

### Requisitos ou Restrições Relacionados
- REQ 05–15 (fluxos de captura, registro, relatório e pagamento) podem ter variação de carga.

---

## ADR-005: Estilo Arquitetural — Service-Based Architecture (SBA)

### Contexto
- Projeto precisa modularidade por domínio (Auth, Billing/Payments, Capture/Reporting, Notifications) e simplicidade operacional inicial.
- Requisitos cobrem autenticação, pagamentos, captura e relatórios (REQ 01–15), com possibilidade de evolução.
- O padrão SBA no "Fundamentals of Software Architecture" recomenda poucos serviços coesos por capacidade de negócio.

### Decisão
- Adotar Service-Based Architecture (SBA) com poucos serviços por capacidade de negócio, coordenados via Gateway/BFF, seguindo o limite definido em ADR-003.
- Padrão de integração híbrido: REST síncrono entre serviços + eventos/outbox assíncronos para workflows e notificações (ver ADR-011).

### Alternativas Consideradas
- Monólito em camadas: entrega rápida, porém acoplamento elevado e extração futura custosa.
- Microservices plenos: alta flexibilidade, mas complexidade de operação/observabilidade não justificada no estágio atual.

### Justificativa
- SBA equilibra modularidade e custo operacional, permitindo deploy/evolução por capacidade de negócio e facilitando futura granularização apenas quando necessário.
- Integração híbrida reduz acoplamento temporal sem multiplicar serviços, preservando simplicidade operacional.

### Consequências
- Positivas: isolamento básico de domínios, melhor alinhamento com equipes/fluxos, caminho de migração controlada; menos serviços que microservices granulares.
- Negativas: ainda exige contratos e observabilidade distribuída; cuidado para não fragmentar além do necessário.

### Requisitos ou Restrições Relacionados
- REQ 01–15; D1 (perfis) e D2 (pacotes).

---

## ADR-006: Integração de Pagamentos (Mercado Pago + PIX/QR Interno)

### Contexto
- REQ 05–07 exigem compra de créditos e pagamento via Mercado Pago ou plataforma Veridt (PIX/QR).
- Necessidade de confirmar pagamento e emitir notificações por e-mail.
- No modelo SBA consolidado (ADR-003/005), pagamentos ficam como subdomínio Payments Adapter dentro do Commerce Service.

### Decisão
- Integrar com Mercado Pago para cartões/balances e oferecer PIX/QR gerado internamente (ou via PSP compatível) como alternativa.
- Tratar notificações/webhooks de pagamento de forma idempotente, usando outbox para eventos internos (confirmar créditos, enviar e-mail) — ver ADR-011.
- Isolar o Payments Adapter como camada anticorrupção dentro do Commerce Service, preservando contratos internos estáveis.

### Alternativas Consideradas
- Único provedor externo (apenas Mercado Pago): simplifica, mas reduz opções de pagamento e resiliência.
- Apenas PIX interno: limita meios de pagamento e pode reduzir conversão.
- Colocar pagamentos como serviço separado: aumenta hops e custo operacional sem necessidade no porte atual.

### Justificativa
- Combinação amplia meios de pagamento, mantém controle sobre PIX e reduz dependência exclusiva de um provedor.
- Idempotência em webhooks evita créditos duplicados ou faltantes; outbox garante consistência com wallet e notificações.
- Manter dentro do Commerce Service reduz latência e simplifica observabilidade entre pagamento e crédito.

### Consequências
- Positivas: maior cobertura de meios, resiliência a falhas de um provedor, melhor conversão; menos serviços para operar.
- Negativas: mais integrações para manter e testar; precisa de monitoramento de dois fluxos e disciplina no Payments Adapter.

### Requisitos ou Restrições Relacionados
- REQ 05–07 (comprar créditos, pagamento, confirmação), D2 (pacotes).

---

## ADR-007: Separação Wallet vs Payments (Subdomínios no Commerce Service)

### Contexto
- Fluxo de compra envolve pagamento externo (Mercado Pago/PIX) e depois crédito interno (saldo) para consumo em registros.
- Misturar integração de pagamento com saldo eleva risco de inconsistências e acoplamento.
- Com SBA consolidada (ADR-003), Payments Adapter e Wallet/Ledger convivem dentro do Commerce Service.

### Decisão
- Manter dois subdomínios internos no Commerce Service:
  - Payments Adapter: integra PSP, recebe webhooks, mantém estado de transação e publica eventos de pagamento confirmado.
  - Ledger/Wallet: lança créditos/débitos internos, garante consistência de saldo e expõe API interna para consumo por registros.
- Usar eventos internos (outbox) para notificar Ledger/Wallet após confirmação de pagamento e para acionar notificações — ver ADR-011.

### Alternativas Consideradas
- Serviço separado para Wallet: mantém isolamento máximo, porém adiciona latência e custo operacional para o porte atual.
- Tratar saldo diretamente no Registry/Capture: simplifica, porém dispersa lógica financeira e complica auditoria.

### Justificativa
- Separação em subdomínios internos reduz blast radius de falhas externas, facilita auditoria do saldo e permite regras transacionais independentes do PSP sem criar mais um serviço.
- Menos hops entre pagamento e crédito, mantendo fronteiras claras de responsabilidade.

### Consequências
- Positivas: consistência melhor do saldo, menor impacto de instabilidades do PSP, evolução independente de regras de consumo de créditos; menos serviços para operar.
- Negativas: precisa coordenação clara entre subdomínios e contratos internos estáveis; requer observabilidade dentro do Commerce Service.

### Requisitos ou Restrições Relacionados
- REQ 05–10, 12–15 (compra, pagamento, consumo de créditos em registros e geração de artefatos).

---

## ADR-008: Estratégia de Captura e Armazenamento de Artefatos

### Contexto
- REQ 08–11 exigem captura de conteúdo (tela/vídeo) e conclusão do registro.
- Artefatos precisam ser guardados para relatórios e download (REQ 14–15).

### Decisão
- Usar Capture Service para orquestrar gravação e armazenar artefatos em storage de objetos.
- Persistir metadados no Registry Service e referenciar artefatos por IDs/URLs assinadas.

### Alternativas Consideradas
- Armazenar artefatos em banco relacional: simples, mas não escalável para binários grandes.
- Embutir captura dentro do frontend: menor controle/segurança e pouca escalabilidade.

### Justificativa
- Storage de objetos é adequado a binários grandes e oferece URLs assinadas; separar metadados mantém consultas leves e escaláveis.

### Consequências
- Positivas: melhor desempenho para uploads/downloads, separação de preocupações, custo otimizado.
- Negativas: requer gestão de expiração de URLs e política de retenção/limpeza.

### Requisitos ou Restrições Relacionados
- REQ 08–11 (captura), REQ 14–15 (relatório/zip), REQ 12–13 (listagens/detalhes).

---

## ADR-009: Geração de Relatório e ZIP de Forma Assíncrona

### Contexto
- REQ 14–15 exigem gerar relatório e pacote zip com artefatos; operações potencialmente pesadas.
- Usuário precisa de resposta ágil ao concluir captura/registro.
- No modelo SBA consolidado (ADR-003), relatório/zip é módulo/worker dentro do Evidence Service.

### Decisão
- Processar geração de relatório/zip de forma assíncrona via fila/worker dentro do Evidence Service.
- Retornar status/ID de tarefa ao usuário; disponibilizar links quando pronto.
- Publicar eventos (outbox) de tarefa concluída para acionar notificações — ver ADR-011.

### Alternativas Consideradas
- Geração síncrona na requisição: simples, porém aumenta latência e risco de timeout.
- Serviço dedicado de Report/Zip separado do Evidence: mais isolamento, porém aumenta hops e custo operacional para o porte atual.
- Fazer geração no Capture Service: acopla responsabilidades e pode degradar captura.

### Justificativa
- Assíncrono reduz tempo de resposta, melhora experiência do usuário e isola workload pesado em workers escaláveis.
- Manter dentro do Evidence Service reduz latência com Registry/artefatos e simplifica observabilidade.

### Consequências
- Positivas: menor latência percebida, melhor escalabilidade para picos de geração; menos serviços a operar.
- Negativas: precisa de mecanismo de notificação/polling e monitoramento de filas; requer disciplina para não acoplar captura a geração.

### Requisitos ou Restrições Relacionados
- REQ 14–15; REQ 10–11 (avisos por e-mail podem incluir disponibilidade do relatório/zip).

---

## ADR-010: Notificações Assíncronas (E-mail)

### Contexto
- REQ 07, 10, 11 exigem confirmações por e-mail de pagamento, captura e gravação.
- Envios podem falhar ou atrasar; não devem bloquear fluxos principais.

### Decisão
- Usar Notification Service com fila para envio assíncrono de e-mails, com retries idempotentes.
- Disparar eventos dos domínios (Commerce/Payments, Evidence/Registry/Report) que alimentam a fila de notificações.
- Seguir padrão outbox/inbox e idempotência definidos em ADR-011.

### Alternativas Consideradas
- Envio síncrono inline: simples, mas aumenta latência e risco de falha encadeada.
- Envio direto por cada serviço sem fila: reduz dependências, porém dificulta retries centralizados e observabilidade.

### Justificativa
- Assíncrono reduz impacto de falhas do provedor de e-mail e evita bloquear usuário; centralizar facilita métricas e retries.

### Consequências
- Positivas: menor latência nos fluxos críticos, resiliência a falhas de e-mail, melhor monitoramento.
- Negativas: requer fila/worker e governança de templates/identidade de remetente.

### Requisitos ou Restrições Relacionados
- REQ 07, 10, 11; depende de eventos dos serviços de pagamento e captura.

---

## ADR-011: Integração e Consistência entre Serviços

### Contexto
- SBA com poucos serviços/coortes (ADR-003/005) precisa integração previsível e resiliente.
- Fluxos críticos (pagamento→crédito, captura→registro→relatório, notificações) exigem consistência e idempotência mesmo com falhas de rede ou webhooks externos.

### Decisão
- Adotar integração híbrida:
  - REST síncrono para consultas/ações interativas entre Gateway/BFF e serviços.
  - Eventos assíncronos entre serviços via outbox → fila/broker → inbox/idempotência para passos críticos (pagamento confirmado, crédito lançado, captura concluída, relatório pronto, e-mail a enviar).
- Padrões obrigatórios:
  - Outbox transacional por serviço para publicar eventos de domínio.
  - Inbox/idempotência para consumir eventos uma vez; uso de idempotency_key em endpoints sensíveis.
  - DLQ e reprocessamento para eventos não entregues.
  - Contratos de eventos versionados e documentados.

### Alternativas Consideradas
- Apenas REST síncrono: mais simples, mas aumenta acoplamento temporal e risco de falhas encadeadas em fluxos longos.
- Apenas eventos: reduz acoplamento, porém complica consultas interativas e não resolve orquestrações simples.

### Justificativa
- Híbrido maximiza responsividade de operações interativas e resiliência de workflows demorados ou dependentes de terceiros (PSP, e-mail).
- Outbox/inbox idempotentes evitam duplicidade e perda de eventos, essencial para pagamentos, wallet e notificações.

### Consequências
- Positivas: menor acoplamento temporal, recuperação mais simples de falhas, consistência eventual controlada; facilita testes e simulação de falhas.
- Negativas: adiciona operação de fila/broker e monitoração de outbox/inbox; requer governança de contratos de eventos.

### Requisitos ou Restrições Relacionados
- REQ 05–15; ADR-002 (confiabilidade), ADR-006/007 (pagamentos/wallet), ADR-009 (relatório), ADR-010 (notificações).

---

## ADR-012: Governança de Dados por Serviço

### Contexto
- SBA consolidada (ADR-003/005) requer fronteiras claras de dados para evitar acoplamento acidental entre serviços.
- Dados sensíveis (CPF, OAB) e registros financeiros (pagamentos, wallet) exigem controles de segurança e retenção específicos.

### Decisão
- Um banco por serviço/coorte (Identity, Commerce, Evidence, Notification), sem tabelas compartilhadas.
- Segregação lógica por schema apenas dentro do mesmo serviço, nunca entre serviços.
- PII isolada em schemas restritos; acesso via views com máscara quando aplicável.
- Roles mínimas por serviço (least privilege); credenciais rotacionadas e armazenadas em secrets manager.
- Particionamento/retention: pagamentos, ledger e registros particionados por tempo; políticas de retenção e arquivamento definidas por domínio.
- Backups e restauração testados por serviço; proibir queries cross-service diretas.

### Alternativas Consideradas
- Banco único compartilhado: simplifica operações, mas cria forte acoplamento e risco de vazamento entre domínios.
- Tabelas compartilhadas entre serviços para "evitar duplicação": reduz redundância aparente, mas quebra autonomia e aumenta risco de bloqueios/locks cruzados.

### Justificativa
- Fronteiras de dados preservam autonomia de deploy e evolução, e limitam o blast radius de falhas ou vazamentos.
- Particionamento e retenção adequados por domínio controlam custo e performance; isolamento de PII reduz superfície de compliance.

### Consequências
- Positivas: menor acoplamento, melhor segurança, tuning específico por domínio, restauração seletiva possível.
- Negativas: múltiplas instâncias para operar, necessidade de padronizar backups/monitoramento e migrações por serviço.

### Requisitos ou Restrições Relacionados
- ADR-001 (segurança), ADR-002 (confiabilidade), ADR-003/005 (SBA), ADR-006/007 (pagamentos/wallet), ADR-009 (relatório), ADR-011 (integração).

---
# Novas ADRs (01/12/2026)
---

## ADR-013: Perfil de Organização com Vínculos por Cargo (Identity Service)

### Contexto
- Novas exigências do cliente chegaram. Uma delas é a criação de um perfil de organização, à qual os usuários previamente cadastrados no sistema poderão ser vinculados em cargos específicos.
- O cadastro da primeira versão (D1) cobre apenas advogado e usuário comum; empresas ficaram fora do escopo inicial, embora a ADR-001 já citasse "empresa" entre os perfis do RBAC.
- A SBA consolidada (ADR-003/005) concentra cadastro, login e papéis no Identity Service; cada serviço é dono dos próprios dados, sem tabelas compartilhadas (ADR-012).
- A nova exigência precisa ser acomodada sem criar acoplamento entre serviços, sem novo serviço e sem redefinir as decisões registradas nas ADRs anteriores.

### Decisão
- Criar o perfil de **organização** como novo agregado do Identity Service:
  - Entidade Organização, criada por um usuário já cadastrado.
  - Entidade de membresia que vincula um usuário existente a uma organização com um **cargo** específico (ex.: proprietário, administrador, membro).
- A organização não possui credenciais nem login próprios: o acesso permanece pelas contas de usuário existentes (JWT, ADR-001), e a autorização passa a combinar o papel global do perfil com o cargo exercido na organização.
- O token passa a carregar claims de organizações e cargos do usuário; quando não as trouxer, o serviço consumidor consulta a API do Identity via REST (ADR-011).
- Commerce, Evidence e Notification resolvem a autorização organizacional exclusivamente por contratos do Identity, sem acesso direto ao seu banco (ADR-012).
- Alterações de membresia (vínculo criado, cargo alterado, vínculo encerrado) podem ser publicadas como eventos pelos padrões da ADR-011, permitindo que consumidores invalidem decisões de autorização em cache.
- Escopo desta decisão: perfil, vínculos e cargos. Compartilhamento de créditos, capturas e relatórios entre membros da organização é decisão futura, a ser registrada em ADR própria.

### Alternativas Consideradas
- Terceiro tipo de cadastro com login próprio (empresa como perfil D1 autônomo): duplicaria contas e credenciais e exigiria mapear vínculos usuário-empresa; contraria o enunciado de que os usuários vinculados já estão cadastrados.
- Serviço dedicado a organizações: aumentaria o isolamento, mas multiplicaria hops, contratos e custo operacional para o porte atual; o critério de granularidade da ADR-003 é dividir apenas com tensões claras de escala, domínio ou propriedade de equipe.
- Replicar membros e cargos em cada serviço consumidor: quebraria a propriedade de dados da ADR-012 e criaria fontes de verdade divergentes para autorização.
- Organização como conta coletiva compartilhada: eliminaria a rastreabilidade por usuário e fragilizaria a auditoria e a revogação exigidas pela ADR-001.

### Justificativa
- Reaproveita o Identity como fonte única de identidade e papéis (ADR-001), sem novo serviço nem novo banco, preservando o equilíbrio entre modularidade e custo operacional da SBA (ADR-003/005).
- Cargos por organização estendem o RBAC de forma natural e mantêm a validação uniforme no Gateway e nos serviços.
- Manter as membresias no banco do Identity respeita a governança de dados (ADR-012) e oferece um ponto único para auditar quem tem acesso a quê.

### Consequências
- Positivas: base pronta para recursos compartilhados no futuro (equipes, cotas, relatórios da organização) sem replantar o modelo de dados; nenhum serviço ou banco novo para operar; autorização por cargo reutilizável via contratos existentes.
- Negativas: tokens podem crescer (claims de organizações) e exigem renovação/invalidação quando cargos mudam; serviços passam a validar dois níveis de papel (global e organizacional), ampliando a superfície de testes de autorização; são necessárias políticas de desligamento de membros, exclusão de organização e transferência do cargo de proprietário.

### Requisitos ou Restrições Relacionados
- Nova exigência do cliente: perfil de organização com vínculos de usuários já cadastrados, por cargos específicos.
- REQ 01–04 (cadastro, recuperação, login/logout, perfis) e D1 (perfis da primeira versão).
- ADR-001 (JWT/RBAC), ADR-003 e ADR-005 (SBA e fronteiras), ADR-011 (integração e eventos), ADR-012 (governança de dados).

---

## ADR-014: Compartilhamento de Créditos e Evidências entre Membros da Organização

### Contexto
- Com o perfil de organização registrado na ADR-013 (membresias e cargos no Identity), surge a necessidade de os membros de uma mesma organização compartilharem recursos: créditos e provas (evidências).
- Hoje o modelo é individual: créditos comprados (REQ 05–07) entram na wallet do usuário que pagou, e cada registro de captura pertence ao usuário que o criou (REQ 08–11); a consulta e o download devem respeitar a propriedade do registro (característica de segurança).
- Wallet/Ledger é subdomínio do Commerce e Registry é subdomínio do Evidence (ADR-003/007/008); as membresias ficam no Identity (ADR-013), e nenhum serviço pode consultar o banco de outro (ADR-012).
- O compartilhamento precisa existir sem violar propriedade, auditabilidade financeira e as fronteiras de dados já estabelecidas.

### Decisão
- Introduzir **escopo de propriedade** nos recursos compartilháveis, escolhido no ato da criação:
  - **Compra de créditos (Commerce/Packages):** o checkout passa a aceitar destino da compra — wallet pessoal ou wallet da organização. Compra para a organização exige cargo autorizado a adquirir créditos (ex.: proprietário, administrador).
  - **Wallet/Ledger (Commerce):** a wallet passa a pertencer a um usuário ou a uma organização; o consumo de créditos por um membro em nome da organização debita o saldo da organização, com lançamento que registra o usuário executor e a organização (auditoria), de forma idempotente (ADR-002/011).
  - **Captura e registro (Evidence/Capture/Registry):** o registro pode ser criado com escopo pessoal ou da organização; registros com escopo de organização ficam visíveis, consultáveis e baixáveis pelos membros conforme o cargo.
- A autorização de compartilhamento é resolvida em cada serviço por meio do Identity (claims do token ou consulta REST, ADR-011/013), que responde se o usuário é membro da organização e qual cargo exerce; nenhum serviço acessa o banco de outro (ADR-012).
- Regras de cargo aplicadas pelos serviços: membros consomem créditos da organização e consultam/baixam registros da organização; cargos administrativos controlam compra de créditos, exclusão e mudança de escopo de registros.
- O consumo de créditos do Evidence continua sendo feito por contrato do Commerce, sem acesso ao seu banco; o que muda é apenas o alvo do débito (wallet pessoal ou da organização).
- Eventos de recursos compartilhados (registro criado com escopo de organização, relatório pronto) seguem o padrão outbox/inbox da ADR-011, permitindo notificações (ADR-010) e rastreabilidade.
- A propriedade original do criador é preservada nos metadados mesmo em registros de escopo de organização, para trilha de auditoria.

### Alternativas Consideradas
- Transferir a propriedade dos registros para a organização (organização como dona de tudo): modelo mais forte, porém exige migração dos registros existentes, perde a atribuição individual imediata e muda o significado de REQ 12–15; pode evoluir depois via nova ADR.
- Replicar membresias e visibilidade em Commerce e Evidence: quebra a propriedade de dados da ADR-012 e cria fontes de verdade divergentes de autorização.
- Pooled de créditos pessoal (qualquer membro gasta os créditos pessoais de outro): mistura dinheiro pessoal e da organização e complica auditoria financeira e reembolso.
- Implementar o compartilhamento apenas no frontend (composição de listas entre usuários): autorização de verdade não ficaria nos serviços, violando a característica de segurança e a ADR-001.

### Justificativa
- Reaproveita as membresias e cargos da ADR-013 como fonte única de autorização, sem novo serviço, sem novo banco e sem trocar provedores ou contratos existentes.
- Escopo escolhido na criação (pessoal ou da organização) mantém os fluxos atuais de REQ 05–15 intactos para quem não usa organização e adiciona o comportamento compartilhado como opção explícita.
- Lançamentos no Ledger com usuário executor e organização preservam a auditabilidade exigida pela característica de observabilidade/auditabilidade e pela ADR-002 (consistência financeira).

### Consequências
- Positivas: membros colaboram sem repasse manual de créditos nem compartilhamento de senhas; consultas, detalhes, relatório e ZIP (REQ 12–15) passam a atender o contexto de equipe; nenhuma mudança estrutural na SBA.
- Negativas: wallet passa a ter dois escopos, exigindo migração/compatibilidade dos saldos e registros existentes e escolha de destino no checkout; revogação de membresia precisa propagar rápido (eventos da ADR-011/013), pois caches de autorização podem conceder acesso desatualizado; a interface precisa distinguir com clareza recursos pessoais e da organização para evitar compras ou exclusões equivocadas.

### Requisitos ou Restrições Relacionados
- Continuação das novas exigências do cliente, após a ADR-013: créditos e provas compartilhados por membros de uma mesma organização.
- REQ 05–07 (compra, pagamento e confirmação, com destino da compra), REQ 08–11 (captura com escopo), REQ 12–13 (listagem e detalhes por escopo), REQ 14–15 (relatório e ZIP de registros da organização).
- ADR-001 (RBAC e autorização), ADR-002 (confiabilidade e idempotência), ADR-003/005 (SBA e fronteiras), ADR-006/007 (pagamentos e wallet), ADR-009 (relatório/ZIP assíncrono), ADR-010 (notificações), ADR-011 (integração e eventos), ADR-012 (governança de dados), ADR-013 (organizações e cargos).

---

## ADR-015: Banco Dedicado por Organização e Implantação On-Premises (não implementada nesta versão)

### Contexto
- Novas demandas de instituições clientes chegaram após o perfil de organização (ADR-013/014):
  - Algumas instituições — principalmente empresas públicas — solicitam que seus dados fiquem em banco de dados isolado do banco principal, por segurança e auditoria de dados.
  - Algumas instituições exigem que o sistema seja instalado na própria infraestrutura da empresa (on-premises), com implantação individualizada.
- A arquitetura atual já adota um banco por serviço (ADR-012: identity, commerce, evidence e notification) e, da forma como foi construída, precisa de oito contêineres Docker para funcionar (aplicações, nginx e bancos).
- Atender cada instituição com banco próprio e/ou instância dedicada multiplicaria bancos, contêineres, migrações, backups e suporte individual por cliente — custo que não cabe no tempo estipulado para esta versão.

### Decisão
- **Não implementar**, nesta versão, banco de dados dedicado por organização nem instalação on-premises personalizada por instituição.
- As duas demandas ficam registradas como requisitos futuros, a serem reavaliados por nova ADR quando houver demanda comercial comprovada e capacidade de operação para suportar clientes individualmente.
- O isolamento exigido por essas instituições permanece atendido no nível lógico: os dados de organização são separados por escopo (ADR-014), a autorização usa membresias e cargos do Identity (ADR-013) e os controles da ADR-012 seguem valendo (privilégio mínimo, PII restrita, backups e restauração testados por serviço).
- A implantação permanece centralizada na infraestrutura do Veridt (docker-compose de dev e de produção), sem instâncias dedicadas por cliente nesta entrega.

### Alternativas Consideradas
- Um banco por organização (tenant-per-database): atenderia literalmente à demanda de isolamento, porém multiplicaria por N o número de bancos por serviço (4 serviços × N organizações), com migrações, backups, restaurações testadas e monitoramento por tenant; inviável no tempo estipulado e contrário à economia de escala da ADR-012.
- Um schema por organização dentro do mesmo banco do serviço: custo menor que banco dedicado, mas ainda multiplica migrações e conexões, e não satisfaz instituições que exigem banco fisicamente separado do principal.
- Instância on-premises dedicada por instituição: atenderia à segunda demanda, porém exige empacotamento de entrega, gestão de versões divergentes, atualizações de segurança e suporte individual por cliente; com oito contêineres por instalação, o custo de operação por cliente é desproporcional ao porte atual da equipe.
- Instância dedicada em nuvem (single-tenant hospedado) por instituição: evita o esforço on-premises, mas mantém N implantações completas para operar, com o mesmo custo multiplicado de migrações, backups e suporte.

### Justificativa
- O custo de operar M bancos e N implantações cresce com o número de clientes; a capacidade atual da equipe e o prazo estipulado não suportam esse crescimento sem comprometer as entregas centrais (REQ 01–15 e as ADRs 013/014).
- O isolamento lógico por organização, combinado aos controles de dados da ADR-012, atende à maior parte das preocupações de segurança e auditoria; o isolamento físico e o on-premises são diferenciais de um segmento específico (empresas públicas) que ainda não justifica o custo.
- Registrar a decisão de não fazer, com as razões, evita que a exigência reapareça como requisito implícito e permite reavaliação objetiva por nova ADR quando houver demanda concreta.

### Consequências
- Positivas: o custo operacional permanece previsível (uma infraestrutura, oito contêineres, quatro bancos); migrações, backups e monitoramento continuam centralizados; o time concentra o prazo nas demandas implementáveis (ADR-013/014) e no produto principal.
- Negativas: instituições que exigem banco isolado ou instalação on-premises não podem ser atendidas nesta versão, com risco de perda desse segmento; a adoção futura de tenant-per-database ou on-premises exigirá retrabalho significativo (ferramentas de provisionamento por tenant, migrações individualizadas, suporte por cliente); as vendas precisam comunicar explicitamente esse limite do produto.

### Requisitos ou Restrições Relacionados
- Demandas de clientes: isolamento do banco de dados em relação ao banco principal (segurança e auditoria de dados, principalmente em empresas públicas); instalação do sistema na infraestrutura própria da instituição.
- ADR-012 (um banco por serviço), ADR-013 (organizações e cargos), ADR-014 (escopo de créditos e evidências), ADR-004 (implantação e escala por serviço), ADR-003/005 (SBA e fronteiras).

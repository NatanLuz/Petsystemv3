# Revisão do atendimento

A recepção confirma a reserva e inicia o atendimento. O veterinário entra com a própria conta, assume o registro, preenche a evolução e conclui. A recepção pode então informar o valor e a forma de pagamento. O registro preserva o veterinário que assumiu, a data de conclusão e o preço e a duração do serviço reservado. A clínica ainda precisa aceitar a ordem de cobrança antes do uso em produção.

A agenda permite escolher um veterinário ativo e filtrar por profissional e data. Reservas antigas continuam válidas sem profissional atribuído. O painel soma o valor cobrado dos atendimentos concluídos no mês da clínica. Essa métrica inclui valores cobrados ainda sem forma de pagamento registrada.

A tela **Equipe** permite ao administrador cadastrar contas, alterar perfis e desativar acessos. As operações de agenda, atendimento e gestão da equipe geram eventos na tabela `audit_events` na mesma transação da alteração. Cada evento registra ação, ator, registro e horário. Defina com a clínica quem poderá consultar os eventos e por quanto tempo serão guardados.

## Verificação e liberação

Na raiz, `node scripts/verificar.mjs` executa PHPUnit em SQLite em memória, os testes de frontend e o build de produção. Os procedimentos de instalação e criação da primeira conta estão no [guia local](setup.md).

Na validação com dados fictícios, o fluxo passou pelo Chromium com os três perfis. Em MariaDB, duas conexões disputaram o mesmo horário e veterinário para pets diferentes. Uma reserva foi criada e a outra recebeu HTTP 422. Uma base SQLite com agendamentos legados preservou os vínculos após as duas migrations, além de passar pelo rollback e reaplicação.

Antes de liberar, faça um backup consistente do banco-alvo e restaure-o em um banco separado. Compare contagens e vínculos e simule o atendimento nessa cópia. Confira o banco selecionado e as migrations pendentes antes de aplicar a atualização ao banco da clínica. Se outra implementação com os mesmos nomes de migrations já tiver sido aplicada, compare o esquema efetivo antes de usar esta revisão.

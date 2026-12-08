# Configuração local — PetSystem V3

Nos exemplos, substitua C:\caminho\Petsystemv3 pelo caminho da sua cópia do projeto.

## Requisitos e dependências

Use CMD no Windows. Verifique `git --version`, `php --version`, `composer --version`, `node.exe --version` e `npm.cmd --version`. PHP mínimo: 8.2, com `pdo_sqlite`, `mbstring`, OpenSSL e demais extensões verificadas pelo Composer. Não é necessário iniciar MySQL/MariaDB.

Use PHP, Composer e Node.js 20 ou posterior disponíveis no PATH do terminal.

Instale as versões dos lockfiles, sem atualizar dependências:

```bat
cd /d C:\caminho\Petsystemv3\backend
composer install
composer check-platform-reqs
cd ..\frontend
npm.cmd ci
```

Dependências já instaladas podem ser reutilizadas quando correspondem aos lockfiles. Não use `composer setup`: ele executa migrations no banco configurado e não é apropriado para essa preparação segura.

## Preparar o ambiente demo

Se `backend\.env.demo` já existe, preserve-o. Para uma instalação nova, a partir da pasta backend:

```bat
if not exist .env.demo copy .env.demo.example .env.demo
notepad .env.demo
```

Ajuste `DB_DATABASE` para o caminho absoluto desta cópia, usando barras normais, por exemplo `C:/caminho/Petsystemv3/backend/database/petsystem_demo.sqlite`. Use `APP_ENV=demo`, `DB_CONNECTION=sqlite`, `DB_URL=` vazio, sessões e cache em arquivo e URLs `127.0.0.1`. O exemplo está preparado para HTTP local com debug desabilitado; não é uma configuração de hospedagem pública.

Gere uma chave **somente se APP_KEY estiver vazio**:

```bat
php artisan --env=demo key:generate
```

Não substitua chaves existentes. Não altere o `.env` original. Não execute `config:show` sem selecionar uma chave: a saída completa pode revelar segredos. Antes de acessar o banco, confirme somente estas opções:

```bat
php artisan --env=demo config:show app.env
php artisan --env=demo config:show database.default
php artisan --env=demo config:show database.connections.sqlite.database
```

Devem indicar `demo`, `sqlite` e o arquivo esperado. Havendo cache de configuração ou variáveis externas divergentes, pare a inicialização e confira a origem. `--env=demo` seleciona o arquivo, mas não elimina variáveis já definidas no processo nem substitui configuração em cache. Limpe cache apenas após confirmar que pertence a esta demonstração e reinicie seu servidor.

Para banco existente: faça backup antes de qualquer migration pendente; não execute `migrate:fresh`, `refresh`, rollback ou seeder sobre dados do cliente. `migrate:status --env=demo` apenas consulta o estado.

Para uma demonstração nova, depois de confirmar o caminho acima, execute em `backend`. O primeiro comando usa criação exclusiva do arquivo. Se ele já existir, interrompa a preparação e siga o procedimento para banco existente.

```bat
php -r "exit(fopen('database/petsystem_demo.sqlite', 'x') === false ? 1 : 0);" && php artisan --env=demo migrate && php artisan --env=demo db:seed --class=DemoDataSeeder
```

O seeder cria dados fictícios. Crie as contas de demonstração pelo comando interativo abaixo.

## Dois terminais CMD

Depois da preparação do banco, terminal 1:

```bat
cd /d C:\caminho\Petsystemv3\backend
php artisan --env=demo serve --host=127.0.0.1 --port=8000
```

Terminal 2:

```bat
cd /d C:\caminho\Petsystemv3\frontend
npm.cmd run dev -- --host 127.0.0.1 --port 5173 --strictPort
```

Abra `http://127.0.0.1:5173`. A API padrão é `http://127.0.0.1:8000/api`. O `frontend/.env` é opcional; o modelo `frontend/.env.example` mostra `VITE_API_URL`. Não misture `localhost` com `127.0.0.1` na mesma sessão. Sanctum/CORS precisam incluir a origem usada. Mantenha os servidores restritos ao computador local.

Reutilize servidores existentes se forem desta cópia e deste ambiente. Não encerre listeners sem identificar a finalidade. Para os servidores iniciados nos terminais acima, use Ctrl+C no respectivo terminal.

## Contas e inspeção sem segredos

Na pasta `backend`, execute `php artisan --env=demo petsystem:create-user` uma vez para cada perfil necessário (admin, receptionist ou veterinarian). Ele exige SQLite demo, e-mail único, senha com pelo menos oito caracteres e confirmação. A senha deve ser digitada pelo proprietário diretamente no terminal. Após criar uma conta de administrador, use a tela Equipe para cadastrar usuários, alterar perfis e desativar acessos.

Na raiz, `php scripts\inspecionar-demo.php --env=demo` confere o ambiente, caminho esperado, disponibilidade, integridade e apenas contagens de contas ativas por perfil. Não mostra nomes, e-mails, senhas ou chaves. Usa `PRAGMA query_only` e recusa conexão divergente. Precisa de banco já existente e migrado.

A matriz real de permissões está no [README](../README.md). A recepção registra o pagamento após a conclusão do atendimento. Veterinários podem concluir com evolução, sem visualizar finanças. Alergias e alertas operacionais da ficha do pet são compartilhados.

## Diagnosticar readiness 503

Consulte `http://127.0.0.1:8000/api/health/live` e `/api/health/ready`. Readiness retorna 503 quando falha a consulta de conexão; não significa automaticamente banco corrompido. Confira o comando que iniciou o servidor, `--env=demo`, caminho SQLite, permissão de acesso, `DB_URL`, variáveis externas e cache. O `.env` original pode apontar a outro banco quando o servidor inicia sem `--env=demo`. Não troque configurações por suposição. Readiness 200 comprova conexão, não valida todo o esquema; confira também migrations e testes.

## Testes seguros

Na raiz do projeto, com as dependências instaladas:

```sh
node scripts/verificar.mjs
```

O verificador executa o PHPUnit com uma chave efêmera, SQLite em memória e um caminho temporário de cache de configuração. Se encontrar configuração local em cache ou `backend/.env.testing`, interrompe a etapa de backend. Em seguida, executa uma vez `npm run verify` em `frontend`. Qualquer etapa com falha resulta em código de saída diferente de zero.

O build é gerado em `frontend/dist`. Registre o aceite dos fluxos de cada perfil em uma cópia descartável. O [relatório de homologação](homologacao.md) descreve as verificações anteriores.

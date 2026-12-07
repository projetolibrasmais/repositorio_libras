<div align="center">
  <img src="public/images/logo.svg" alt="Logo da Plataforma Digital Libras+" width="150">
  <h1>Plataforma Digital Libras+</h1>
  <p>Repositório multidisciplinar de sinais em Libras para consulta e catalogação.</p>
</div>

## Sobre o projeto

A plataforma reúne sinais associados a categorias e oferece busca, catálogo e páginas de detalhe com vídeo, imagens, definição e características do sinal. A área administrativa permite gerenciar sinais, categorias, materiais, usuários, funções e permissões, contatos e registros de atividade.

### Tecnologias e requisitos

| Componente | Requisito |
| --- | --- |
| Backend | PHP 8.2 ou superior em produção, Laravel 12 e Composer; as dependências de desenvolvimento do `composer.lock` exigem PHP 8.3, 8.4 ou 8.5 |
| Banco de dados | MySQL ou outro banco configurado e suportado pelo Laravel; o exemplo de produção usa MySQL |
| Frontend | Node.js 20.19+ ou 22.12+, npm, Vite 7, Tailwind CSS 3 e Alpine.js 3 |
| Servidor web | Nginx ou Apache com a raiz do site apontando para `public/`; para Nginx, use PHP-FPM |
| Extensões PHP | PDO do banco escolhido, mbstring, OpenSSL, XML, ctype, fileinfo e zip; confira também com `composer check-platform-reqs --no-dev` |
| Serviços | SMTP para convites, respostas a contatos e recuperação de senha; processo de fila quando usar `QUEUE_CONNECTION=database` |

Os materiais são guardados em `storage/app/public` e aparecem na página pública Sobre, com prévia de PDF e download dos demais formatos aceitos. Vídeos e imagens dos sinais ficam em `storage/app/sinais`, fora do acesso estático público. As rotas de mídia permitem acesso público apenas a sinais publicados; para os demais, exigem login e `view_sinais`. O sistema usa autenticação do Laravel Breeze e permissões do Spatie.

### Arquivos aceitos e limites de upload

Os limites abaixo são aplicados no cadastro e na edição pelos requests em `app/Http/Requests`:

| Arquivo | Formatos aceitos | Limite por arquivo |
| --- | --- | --- |
| Vídeo do sinal | MP4, AVI, MOV e WMV | 50 MiB (`max:51200`) |
| Imagens do sinal | JPG, JPEG, PNG, GIF e WEBP | 5 MiB (`max:5120`) |
| Material | PDF, DOC, DOCX, XLS, XLSX, PPT, PPTX, TXT, ODT, ODS e ODP | 20 MiB (`max:20480`) |

O cadastro de sinal exige um vídeo; as imagens são opcionais, com máximo de **19 por envio**. SVGs não são aceitos nos uploads. As respostas de mídia usam CSP restritiva, sem execução de scripts. Como o vídeo e as imagens podem ser enviados juntos, o limite da requisição precisa comportar a soma dos arquivos e os demais campos do formulário.

O exemplo de servidor abaixo permite até **20 arquivos por requisição**: um vídeo de 50 MiB e até 19 imagens de 5 MiB somam 145 MiB. O teto de 160 MiB deixa espaço para os campos e o multipart. Para alterar a quantidade, ajuste as validações e o componente de upload junto com `max_file_uploads`, `post_max_size` e `client_max_body_size`.

## Instalação para desenvolvimento

1. Clone o repositório e entre na pasta do projeto.
2. Instale as dependências e crie o arquivo de ambiente:

   ```bash
   composer install
   npm ci
   cp .env.example .env
   php artisan key:generate
   ```

3. Configure `APP_URL`, banco de dados e e-mail no `.env`. O `DB_HOST=db` do exemplo pressupõe um serviço chamado `db`; altere-o para o endereço do seu banco. Para desenvolvimento local em HTTP, use `APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://localhost:8000` e `SESSION_SECURE_COOKIE=false`.
4. Prepare o banco, os arquivos públicos e os assets:

   ```bash
   php artisan migrate
   php artisan db:seed --class=PermissionSeeder
   php artisan db:seed --class=RoleSeeder
   php artisan db:seed --class=CategoriaSeeder
   php artisan db:seed --class=UserSeeder
   php artisan storage:link
   npm run build
   ```

5. Para desenvolvimento, execute `composer run dev`. Esse script inicia o servidor Laravel, a fila e o Vite.

Use também os limites PHP de upload descritos na seção de produção no PHP que executa `artisan serve`. Para o primeiro acesso, siga a orientação sobre o `UserSeeder` abaixo.

Para gerar 200 sinais **fictícios** em um ambiente de teste, execute `php artisan db:seed --class=SinalSeeder`. Esse seeder não faz parte da carga inicial de produção.

## Publicação em produção

O repositório não inclui configuração de Docker Compose. Os passos abaixo consideram um servidor Linux com Nginx, PHP-FPM e MySQL; adapte caminhos, usuário do serviço web e versão do socket PHP à sua infraestrutura.

1. **Prepare os serviços.** Instale PHP 8.2+, extensões necessárias, Composer, Node.js/npm, MySQL, Nginx e PHP-FPM. Crie um banco e um usuário próprios para a aplicação. Configure HTTPS no servidor web ou proxy reverso.

2. **Envie o código e instale as dependências.** No diretório da aplicação:

   ```bash
   composer install --no-dev --prefer-dist --optimize-autoloader
   composer check-platform-reqs --no-dev
   npm ci
   npm run build
   cp .env.example .env
   ```

   Se o `.env` já existir em uma atualização, preserve-o. O build gera `public/build`; Node.js não precisa permanecer no servidor se os assets forem gerados antes da publicação.

3. **Configure o `.env`.** Defina, no mínimo:

   ```dotenv
   APP_NAME="Plataforma Digital Libras+"
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://seu-dominio.example
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=nome_do_banco
   DB_USERNAME=usuario_da_aplicacao
   DB_PASSWORD=senha_forte
   APP_LOCALE=pt_BR
   APP_FALLBACK_LOCALE=pt_BR
   SESSION_DRIVER=database
   SESSION_SECURE_COOKIE=true
   CACHE_STORE=database
   QUEUE_CONNECTION=database
   MAIL_MAILER=smtp
   MAIL_HOST=servidor_smtp
   MAIL_PORT=587
   MAIL_USERNAME=usuario_smtp
   MAIL_PASSWORD=senha_smtp
   MAIL_FROM_ADDRESS=contato@seu-dominio.example
   MAIL_FROM_NAME="${APP_NAME}"
   ```

   Use valores reais e mantenha o `.env` fora do controle de versão. As pastas `storage/app/public` e `storage/app/sinais` precisam ser persistentes entre publicações. As migrations incluem as tabelas de sessões, cache e fila usadas nessa configuração.

   Configure o `php.ini` do **PHP-FPM** (não apenas o PHP da linha de comando) para os uploads:

   ```ini
   file_uploads = On
   upload_max_filesize = 50M
   post_max_size = 160M
   max_file_uploads = 20
   ```

   Garanta espaço e permissão de escrita no diretório temporário de uploads do PHP, em `storage/app/public` e em `storage/app/sinais`. Reinicie ou recarregue o PHP-FPM após alterar a configuração. Se houver proxy reverso na frente do Nginx, configure nele um limite de requisição de pelo menos 160 MiB. Os limites individuais de 5 MiB para imagens e 20 MiB para materiais continuam sendo impostos pela aplicação.

4. **Inicialize a aplicação e o banco.**

   ```bash
   php artisan key:generate
   php artisan migrate --force
   php artisan db:seed --class=PermissionSeeder --force
   php artisan db:seed --class=RoleSeeder --force
   php artisan db:seed --class=CategoriaSeeder --force
   php artisan db:seed --class=UserSeeder --force
   php artisan storage:link
   php artisan optimize
   ```

   Gere `APP_KEY` somente na primeira implantação. Em atualizações, mantenha a chave existente. Os quatro seeders acima compõem a **carga inicial**; não os execute novamente sem verificar os dados existentes. Permissões, funções e usuário usam criação direta; o seeder de categorias usa `updateOrCreate`.

   O `UserSeeder` cria `projetolibras@unimontes.br` com a função `Super-Admin`, **sem senha** e sem enviar convite. Confirme que a equipe tem acesso a essa caixa de e-mail ou ajuste o endereço no seeder antes da carga inicial. Com o SMTP configurado, acesse `/forgot-password` para definir a senha pelo link recebido. Não há cadastro público de usuários; os demais usuários são cadastrados pela administração e recebem convite.

5. **Aponte o servidor web para `public/`.** Exemplo mínimo de Nginx; ajuste domínio, caminho e socket PHP:

   ```nginx
   server {
       listen 80;
       server_name seu-dominio.example;
       root /var/www/librasmais/public;
       index index.php;
       client_max_body_size 160M;

       # Bloqueia URLs antigas que poderiam contornar a autorização da mídia.
       # Mantenha esta regra antes das demais locations por expressão regular.
       location ~* ^/storage/(videos|imagens)(/|$) {
           return 404;
       }

       location / {
           try_files $uri $uri/ /index.php?$query_string;
       }

       location = /index.php {
           include fastcgi_params;
           fastcgi_pass unix:/run/php/php8.2-fpm.sock;
           fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
       }

       location ~ \.php$ {
           return 404;
       }

       location ~ /\.(?!well-known).* {
           deny all;
       }
   }
   ```

   Habilite HTTPS no Nginx ou no proxy reverso. Garanta permissão de escrita ao usuário do PHP-FPM em `storage/` e `bootstrap/cache/`. O diretório `public/storage` deve apontar para `storage/app/public`.

6. **Mantenha a fila ativa.** Com `QUEUE_CONNECTION=database`, execute `php artisan queue:work --sleep=3 --tries=3 --max-time=3600` por um gerenciador de processos, como systemd ou Supervisor, com reinício automático. Após cada publicação, execute `php artisan queue:restart`.

7. **Verifique a instalação.** Valide a configuração com `nginx -t` antes de recarregar o Nginx. Acesse a página inicial e `/admin/login`, faça login e teste busca, envio de e-mail e uploads próximos dos limites, incluindo vídeo com imagens no mesmo envio. Confirme que sinais com status `publicado` aparecem na área pública e que sinais `catalogado` e `em_validacao` retornam 404 no detalhe e nas URLs de mídia para visitantes. Os materiais cadastrados aparecem na página pública Sobre. Confira os logs em `storage/logs` e faça backup regular do banco e das duas pastas de arquivos.

### Atualizações posteriores

Faça backup antes de atualizar. Vídeos e imagens são armazenados diretamente em `storage/app/sinais`; não crie um link público para essa pasta.

Publique o código em manutenção e execute:

```bash
php artisan down
composer install --no-dev --prefer-dist --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan config:clear
php artisan optimize
php artisan queue:restart
php artisan up
```

Preserve o `.env`, a chave da aplicação, o banco, `storage/app/public` e `storage/app/sinais`.

### Regras administrativas e testes

Operadores só podem conceder permissões que já possuem e funções compostas por essas permissões; apenas Super-Admin pode conceder a função Super-Admin. Ninguém pode editar as próprias funções. Contas mais privilegiadas também são protegidas contra alteração por operadores com menos permissões.

Se o envio de um convite falhar, a conta permanece cadastrada e a tela informa a falha. Use **Reenviar convite** nos detalhes do usuário; não é necessário repetir o cadastro. O formulário público de contato aceita até cinco tentativas por minuto e mensagens de até 10.000 caracteres. Usuários têm exclusão permanente; não há rotas de restauração de usuários.

Para executar a suíte, instale as dependências de desenvolvimento, habilite `pdo_sqlite` no PHP CLI e rode `php artisan test`. Os testes usam SQLite em memória e discos temporários para os cenários de upload. Para consultar dependências, use `composer audit --locked --no-dev` e `npm audit`.

## Desenvolvimento

Projeto desenvolvido por **Matheus de Sousa Barbosa** e **Caio Luis Silva Macedo**.

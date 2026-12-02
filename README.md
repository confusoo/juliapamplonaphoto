# Júlia Pamplona — Fotografia

Portefólio estático, responsivo e pronto para alojamento HTML/PHP da Hostinger. Não usa Node.js, bases de dados, chaves secretas ou comandos de build: o `index.html` está na raiz e carrega `portfolio.json`, `styles.css`, `script.js` e `assets/` diretamente.

## Publicar na Hostinger

### Ligação ao GitHub

1. Na hPanel, abre o site em **Websites → Manage site → Advanced → Git**.
2. Liga o GitHub e escolhe `confusoo/juliapamplonaphoto`, branch `main` e a raiz do repositório como diretório.
3. Publica em `public_html`. O Hostinger serve o `index.html` da raiz; não há pasta `dist` nem build a configurar.
4. Se a integração Git estiver disponível no teu plano, os pushes para a branch ligada voltam a publicar o site automaticamente.

O guia atual da Hostinger explica a integração [Deploy a Git repository in Hostinger](https://www.hostinger.com/support/1583302-how-to-deploy-a-git-repository-in-hostinger/). Também podes enviar o conteúdo desta pasta para `public_html` pelo Gestor de Ficheiros.

## Editar fotografias e ordem

1. Abre `https://o-teu-dominio/manage.html` no Chrome ou Edge.
2. Clica **Escolher pasta** e seleciona a cópia local deste repositório (a pasta que contém `index.html`, `portfolio.json` e `assets/`).
3. Arrasta os cartões ou usa as setas para mudar a ordem. Edita títulos, legendas, texto alternativo, categoria e formato. Podes adicionar ou trocar fotografias, alterar as imagens da capa e da secção “Sobre”, e gerir categorias.
4. Clica **Guardar alterações**. O editor escreve o novo `portfolio.json` e as imagens selecionadas em `assets/` na pasta local que escolheste.
5. Publica as alterações no GitHub através do teu fluxo habitual. Se a Hostinger estiver ligada a esta branch, o push desencadeia a atualização.

O editor não altera ficheiros no servidor diretamente; só escreve na pasta local escolhida no seletor do browser. Isto evita guardar credenciais ou disponibilizar uma API de escrita no site. Para editar sem o gestor visual, as categorias e fotografias também estão organizadas em `portfolio.json`; cada imagem fica em `assets/`.

## Pré-visualizar localmente

Abre um terminal nesta pasta e inicia um servidor estático local, por exemplo `python -m http.server 8000`; visita `http://localhost:8000`. O gestor visual precisa de Chrome ou Edge e de HTTPS ou `localhost` para ter permissão de escrita na pasta selecionada.



In the editor, **Mostrar na galeria** hides or restores a photo without removing it from the library. Cover and About selections are independent. Under **Texto e alinhamento**, expand a section to change its wording and alignment, then save and publish the updated portfolio.json.

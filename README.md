# WP AI Assistant

A WordPress plugin that adds an AI chat bubble to your website. Visitors can ask questions and the assistant answers **using the content of the whole site** (posts, pages, products and other public content), with links to the pages it used.

- Works for **all visitors**, no login or account needed.
- Each visitor gets their own **anonymous session**, so their conversation stays open as they move between pages.
- Every question is **logged**, so admins can see what people ask.
- Up to **3 suggested questions** in the chat, each with an optional custom answer.

> The AI answers come from the [OpenAI API](https://platform.openai.com/). You need your own API key, and each AI answer is billed to that key.

---

## Contents

- [Features](#features)
- [Installing the plugin on a WordPress site](#installing-the-plugin-on-a-wordpress-site)
- [Configuration](#configuration)
- [Seeing what visitors ask](#seeing-what-visitors-ask)
- [Development: getting started on your computer](#development-getting-started-on-your-computer)
- [Testing locally without a WordPress site](#testing-locally-without-a-wordpress-site)
- [Creating a release zip](#creating-a-release-zip)
- [Project structure](#project-structure)
- [How it works](#how-it-works)
- [REST API](#rest-api)
- [Database tables](#database-tables)
- [Hooks for developers](#hooks-for-developers)
- [Privacy](#privacy)
- [Troubleshooting](#troubleshooting)

---

## Features

**For visitors**
- Floating chat bubble in the bottom-right corner of every page.
- Answers based on everything published on the site, including links to read more.
- The interface is in **Bulgarian**; the assistant replies in the visitor's language.
- Replies in the visitor's language.
- Conversation stays open across page loads; a **New chat** button starts over.
- Works on mobile.

**For site owners**
- **AI Assistant → Conversations**: every conversation, with search, question counts, the page where it started and the full transcript.
- **AI Assistant → Settings**: API key, model, chat title, welcome message, suggested questions and extra instructions for the assistant.
- Suggested questions can have a **fixed answer**: it is shown instantly, with no AI call and no cost.
- Built-in **rate limiting** (30 messages per 10 minutes per IP address) to protect your OpenAI bill.

---

## Installing the plugin on a WordPress site

You install the plugin from a **zip file**. The zip contains only the files WordPress needs. It does **not** contain `node_modules` or the React source code.

1. Get the zip:
   - from the project's GitHub **Releases** page, if one is published, **or**
   - build it yourself: see [Creating a release zip](#creating-a-release-zip).
2. In WordPress admin go to **Plugins → Add New → Upload Plugin**.
3. Choose `wp-ai-assistant.zip`, click **Install Now**, then **Activate**.
4. Either add your OpenAI API key (see [Configuration](#configuration)), **or** turn off **AI answers** and write answers for your suggested questions. **The chat bubble stays hidden until one of these is done.**

> ⚠️ Don't upload the zip that GitHub's green **Code → Download ZIP** button gives you. It contains the source code, not the built plugin, so the chat would not load.

**Updating:** from version 1.2.0 the plugin updates itself from this repository's GitHub **Releases**. When a new release is published, WordPress shows **Update now** on the **Plugins** page, like for any other plugin, and you can turn on **Enable auto-updates**. WordPress checks every 12 hours; click **Check for updates** under the plugin's name to check right away. Your settings and conversations are kept, because they're stored in the database.

If you have version 1.1.0 or older, upload the 1.2.0 zip once by hand: **Plugins → Add New → Upload Plugin**, then **Replace current with uploaded**. After that, updates come automatically.

---

## Configuration

### OpenAI API key

Create a key at <https://platform.openai.com/api-keys>, then use **one** of these options:

**Option A (recommended):** add it to `wp-config.php`, above the line `/* That's all, stop editing! */`:

```php
define('WP_AI_ASSISTANT_OPENAI_KEY', 'sk-...');
```

This keeps the key out of the database and database backups.

**Option B:** enter it in **AI Assistant → Settings → OpenAI API key**. The field is never pre-filled. Leave it empty to keep the saved key, or enter `-` to remove it.

### Settings page

| Setting | What it does |
|---|---|
| **Chat widget** | Turns the chat bubble on or off for the whole site. |
| **AI answers** | **On** (default): visitors can type any question, and the AI answers by searching the whole site. **Off**: questions-only mode. Visitors can only click your suggested questions and see your own answers. There is no text box, no site search and no OpenAI calls, so no API key is needed. Only questions that have an answer are shown. |
| **Model** | The OpenAI model to use. Leave empty for the default (`gpt-6-luna`). |
| **Chat title** | Text in the chat header. |
| **Welcome message** | The first message visitors see. |
| **Suggested questions** | Up to 3 question buttons. Each can have an **answer**: if it's filled in, that answer is shown instantly, without calling the AI. If it's empty, the AI answers from the site's content (only when **AI answers** is on). Leave a question empty to hide its button. With AI answers on, the buttons show in an empty chat; with it off, they stay below the answers so visitors can pick another question. |
| **Extra instructions** | Extra rules for the assistant, for example *"Always be friendly and mention our newsletter when relevant."* |

---

## Seeing what visitors ask

Go to **AI Assistant → Conversations**.

- The top of the page shows the total number of conversations and questions, and how many questions were asked in the last 7 days.
- Each row shows the **first question**, the number of questions, the page the visitor was on, and the dates.
- Click a question to read the **full conversation**. You can also delete it from there.
- Use **Search questions** to find conversations that mention a word or topic.

Questions are saved **before** the AI is called, so they are logged even if the AI request fails.

---

## Development: getting started on your computer

### What you need

| Tool | Why | Download |
|---|---|---|
| **Node.js 22 or newer** (includes npm) | To build the chat widget | <https://nodejs.org/> (pick the LTS version) |
| **Git** | To clone the repository | <https://git-scm.com/> |
| A code editor | To edit the code | e.g. [VS Code](https://code.visualstudio.com/) |

You do **not** need PHP, MySQL or a WordPress site to get started. See [Testing locally](#testing-locally-without-a-wordpress-site).

Check that Node is installed:

```bash
node -v   # should print v22.x or higher
npm -v
```

### First-time setup

```bash
# 1. Download the code
git clone https://github.com/<your-username>/wp-ai-assistant.git
cd wp-ai-assistant

# 2. Install the JavaScript dependencies (creates node_modules/)
npm install

# 3. Build the chat widget (creates assets/chat.js and assets/chat.css)
npm run build
```

> **Why isn't `node_modules` in the repository?** It holds hundreds of MB of third-party code that `npm install` downloads again from `package.json` and `package-lock.json`. Never commit it. It is already listed in `.gitignore`. The `assets/` and `dist/` folders are ignored too, because they are generated by the build.

### Available commands

| Command | What it does |
|---|---|
| `npm install` | Installs dependencies. Run once after cloning, and again whenever `package.json` changes. |
| `npm run build` | Builds `src/` into `assets/chat.js` and `assets/chat.css`. |
| `npm run watch` | Same as `build`, but rebuilds automatically every time you save a file in `src/`. Handy while developing. |
| `npm run zip` | Builds, then creates `dist/wp-ai-assistant.zip`, ready to upload to WordPress. **Windows only.** For Mac/Linux, see below. |

### Making changes

- **PHP files** (`wp-ai-assistant.php`, `inc/`): no build needed; reload the page to see changes.
- **Chat widget** (`src/main.tsx`, `src/chat.css`): run `npm run build`, or keep `npm run watch` running, then reload the page.

---

## Testing locally without a WordPress site

[WordPress Playground](https://wordpress.github.io/wordpress-playground/) runs a complete WordPress on your computer using only Node.js.

From the project folder (after `npm install` and `npm run build`):

```bash
npx @wp-playground/cli@latest server --mount=.:/wordpress/wp-content/plugins/wp-ai-assistant --blueprint=./playground-blueprint.json --login
```

Then open the address it prints (usually <http://127.0.0.1:9400>). You're already logged in as admin.

`playground-blueprint.json` sets up the test site automatically:
- activates the plugin,
- creates 3 sample posts,
- fills in example suggested questions (two with custom answers, one answered by the AI),
- saves a **placeholder** API key so the chat bubble appears.

With the placeholder key, the custom answers work, but AI answers show an error. To test real AI answers, enter your own key in **AI Assistant → Settings**.

**Things to try:**
1. Click a suggested question that has a custom answer. The answer should appear instantly.
2. Ask something about the sample posts, e.g. *"How do I make my site faster?"* (needs a real API key).
3. Reload the page. The conversation should still be there.
4. Open a private/incognito window. You are now a new visitor with an empty chat.
5. Open **/wp-admin → AI Assistant → Conversations** and check that both visitors' questions are there.

The Playground site is **reset every time** you start it. Press `Ctrl+C` to stop it.

---

## Creating a release zip

### Windows

```bash
npm run zip
```

This creates `dist/wp-ai-assistant.zip` containing:

```
wp-ai-assistant/
├── wp-ai-assistant.php
├── inc/
├── assets/
│   ├── chat.js
│   └── chat.css
└── lib/
    └── plugin-update-checker/
```

The script uses Windows' built-in `tar` rather than PowerShell's `Compress-Archive`. The zip that `Compress-Archive` creates in Windows PowerShell 5.1 can break on Linux web servers.

### Mac / Linux

```bash
npm run build
mkdir -p dist/wp-ai-assistant
cp -R wp-ai-assistant.php inc assets lib dist/wp-ai-assistant/
cd dist && zip -r wp-ai-assistant.zip wp-ai-assistant && rm -rf wp-ai-assistant
```

### Publishing a release on GitHub (sends the update to every site)

A GitHub Action ([.github/workflows/release.yml](.github/workflows/release.yml)) builds the zip and publishes the release when you push a version tag.

1. In `wp-ai-assistant.php`, increase the version in **both** places, e.g. `1.2.0` → `1.2.1`:
   - the `Version:` line in the header
   - `define('WP_AI_ASSISTANT_VERSION', '...')`
2. Commit and push, then push a tag with the same version and a `v` in front:

   ```bash
   git commit -am "Release 1.2.1"
   git tag v1.2.1
   git push origin main v1.2.1
   ```

3. The Action checks that the tag matches the version, builds the chat, and creates a release with `wp-ai-assistant.zip` attached. Follow it in the repository's **Actions** tab.

Sites with the plugin installed then see **Update now** within 12 hours, or right away after **Check for updates**.

The updater installs the attached `wp-ai-assistant.zip`, never the source code. It needs the repository to stay **public**.

---

## Project structure

```
wp-ai-assistant/
├── wp-ai-assistant.php          # Plugin entry point: loads classes, creates DB tables, adds the chat to the site
├── inc/
│   ├── class-chat-api.php           # POST /chat – handles a visitor's message
│   ├── class-content-search.php     # Finds the site content most relevant to a question
│   ├── class-openai-client.php      # Calls the OpenAI Responses API
│   ├── class-rate-limiter.php       # Limits messages per IP address
│   ├── class-session-manager.php    # Anonymous visitor sessions (cookie + DB)
│   ├── class-session-api.php        # POST /session
│   ├── class-conversation-manager.php  # Database access for conversations/messages
│   ├── class-conversation-api.php   # GET/DELETE a visitor's own conversations
│   └── class-admin.php              # Admin pages: Conversations and Settings
├── lib/plugin-update-checker/   # Updates from GitHub Releases (third-party library, MIT)
├── .github/workflows/release.yml  # Builds the zip and publishes a release on a v* tag
├── src/                         # Chat widget source (React + TypeScript)
│   ├── main.tsx
│   └── chat.css
├── assets/                      # Built widget (generated, not in git)
├── dist/                        # Release zip (generated, not in git)
├── build-zip.ps1                # Creates the release zip (Windows)
├── playground-blueprint.json    # Local test site setup
├── package.json / package-lock.json
├── vite.config.ts / tsconfig.json
└── README.md
```

---

## How it works

1. **The widget loads.** On every front-end page, WordPress loads `assets/chat.js`. It adds the chat bubble to the page.
2. **A visitor sends a message.** The widget sends it to `POST /wp-json/ai-assistant/v1/chat`.
3. **Session.** On the first message, the server creates an anonymous session. The visitor gets a random token in an HttpOnly cookie (`wp_ai_chat_session`, valid for 30 days). Only a SHA-256 hash of the token is stored in the database.
4. **Custom answers.** If the message matches a suggested question that has a custom answer, that answer is saved and returned immediately. OpenAI isn't called.
5. **Finding relevant content.** Otherwise, keywords are taken from the question (and the previous question, so that follow-ups like *"how much does it cost?"* work). Bulgarian words are shortened to their stem, so *цените* also finds *цени*. WordPress search looks through **every public content type** (posts, pages, WooCommerce products, etc., but not media files), and the **6 best matches** (up to 4,000 characters each) are sent to the AI with their titles, URLs, categories and, for products, price and stock.
6. **The AI answers.** The question, the last 20 messages of the conversation and the matching content are sent to the OpenAI Responses API. The assistant is told to answer **only** from that content and to say so when it can't find the answer.
7. **Saving.** The question and the answer are saved and appear in **AI Assistant → Conversations**.

The conversation ID is kept in the browser's `localStorage`, so the chat is restored after a page reload. The server only returns a conversation to the visitor whose session cookie owns it.

---

## REST API

Namespace: `/wp-json/ai-assistant/v1`

| Method | Route | Description | Access |
|---|---|---|---|
| `POST` | `/chat` | Send a message. Body: `{ "message": "...", "conversation_id": "<uuid or empty>", "page_url": "..." }`. Returns `{ "reply", "conversation_id" }`. | Public |
| `POST` | `/session` | Start an anonymous session (optional, `/chat` does this automatically). | Public |
| `GET` | `/conversations` | List the visitor's own conversations. | Visitor with a session |
| `GET` | `/conversations/{id}` | Get one of the visitor's conversations with its messages. | Visitor with a session |
| `DELETE` | `/conversations/{id}` | Delete one of the visitor's conversations. | Visitor with a session |

Messages can be at most **1,000 characters**.

---

## Database tables

Created when the plugin is activated (and updated automatically when the plugin is updated). `wp_` is your site's table prefix.

| Table | Contents |
|---|---|
| `wp_ai_chat_sessions` | Anonymous sessions: token hash, created / last seen / expiry dates. |
| `wp_ai_conversations` | One row per conversation: ID, session, title (the first question), page URL, dates. |
| `wp_ai_messages` | Every message: conversation ID, role (`user` / `assistant`), text, date. |

Deactivating or deleting the plugin does **not** delete these tables.

---

## Hooks for developers

Add these to your theme's `functions.php` or a small custom plugin.

| Filter | Default | Example |
|---|---|---|
| `wp_ai_assistant_post_types` | all public post types except `attachment` | Search only posts and pages: `add_filter('wp_ai_assistant_post_types', fn() => ['post', 'page']);` |
| `wp_ai_assistant_post_details` | price and stock for WooCommerce products | Add extra facts (e.g. custom fields) to a page's text sent to the AI. Receives `$details`, `$post`. |
| `wp_ai_assistant_rate_limit` | `30` | Messages allowed per IP address per window. |
| `wp_ai_assistant_rate_window` | `600` (seconds) | Length of the rate-limit window. |
| `wp_ai_assistant_client_ip` | `REMOTE_ADDR` | **Needed behind Cloudflare or another proxy.** Otherwise every visitor shares one IP and one limit. |
| `wp_ai_assistant_max_output_tokens` | `1200` | Maximum length of an AI answer. |
| `wp_ai_assistant_system_instructions` | built-in prompt | Replace or extend the assistant's instructions. |

Example for Cloudflare:

```php
add_filter('wp_ai_assistant_client_ip', function ($ip) {
    return $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $ip;
});
```

| Constant | Description |
|---|---|
| `WP_AI_ASSISTANT_OPENAI_KEY` | OpenAI API key (set in `wp-config.php`). Takes priority over the key saved in Settings. |

---

## Privacy

This plugin **stores everything visitors type** in the chat and **sends questions and your site's content to OpenAI**. If your visitors are in the EU (GDPR) or other regulated regions:

- Mention the chat, the data it stores and OpenAI as a processor in your **privacy policy**.
- Don't encourage visitors to type personal data into the chat.
- Delete old conversations you no longer need (**AI Assistant → Conversations → open one → Delete**).

The plugin does **not** store IP addresses or names. IP addresses are only used temporarily for rate limiting, as a hashed key in a WordPress transient. Requests are sent to OpenAI with `store: false`.

---

## Troubleshooting

| Problem | What to check |
|---|---|
| The chat bubble doesn't appear | Is **Chat widget** enabled in Settings? With **AI answers** on, is an API key set? With it off, does at least one suggested question have an answer? Does `assets/chat.js` exist in the installed plugin (i.e. did you upload a zip built with `npm run zip`)? Clear any page-cache plugin. |
| *"The assistant is not available right now"* | The OpenAI request failed. Enable `WP_DEBUG_LOG` in `wp-config.php` and check `wp-content/debug.log` for lines starting with `[WP AI Assistant]`. Common causes: wrong API key, wrong model name, no credit on the OpenAI account. |
| *"You are sending messages too quickly"* | The rate limit was reached. Wait 10 minutes, or raise it with the `wp_ai_assistant_rate_limit` filter. |
| Every visitor hits the rate limit at once | The site is behind a proxy/CDN. Use the `wp_ai_assistant_client_ip` filter (see above). |
| The conversation resets on every page | The session cookie isn't being saved. Check that a caching/security plugin isn't stripping cookies from `/wp-json/` responses. |
| The AI says it can't find something that is on the site | The search works with keywords. Try phrasing that uses words from the page. Make sure the page is **published** and not password-protected. Text added by page builders as widgets, or stored in custom fields, may not be searchable (see `wp_ai_assistant_post_details`). |
| `npm run build` fails | Run `npm install` first. Check `node -v` is 22 or higher. |
| `npm run zip` fails on Mac/Linux | That script is Windows-only. Use the [Mac/Linux commands](#mac--linux). |

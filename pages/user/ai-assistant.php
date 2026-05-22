<?php
session_start();
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';

$db = getDb();




if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = $_SESSION['user_id'];

$stmtUser = $db->prepare("SELECT name FROM users WHERE id = ?");
$stmtUser->execute([$userId]);

$user = $stmtUser->fetch(PDO::FETCH_ASSOC);

$userName = $user['name'] ?? 'User';

$initials = implode(
    '',
    array_map(
        fn($w) => strtoupper($w[0]),
        array_slice(explode(' ', trim($userName)), 0, 2)
    )
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Assistant – Basira</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= basePath('/styles.css') ?>">
    <style>
        /* Chat Specific Layout */
        .chat-container {
            display: flex;
            flex-direction: column;
            height: calc(100vh - 180px);
            background: var(--bg2);
            border-radius: 12px;
            border: 1px solid var(--border);
            overflow: hidden;
        }
        #chat-messages {
            flex: 1;
            overflow-y: auto;
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        .msg {
            max-width: 80%;
            padding: 0.75rem 1rem;
            border-radius: 12px;
            font-size: 0.9rem;
            line-height: 1.5;
        }
        .msg-ai {
            align-self: flex-start;
            background: var(--bg3);
            color: var(--fg);
            border-bottom-left-radius: 2px;
        }
        .msg-user {
            align-self: flex-end;
            background: var(--accent);
            color: white;
            border-bottom-right-radius: 2px;
        }
        .chat-input-area {
            padding: 1rem;
            background: var(--bg);
            border-top: 1px solid var(--border);
            display: flex;
            gap: 0.75rem;
        }
        #user-input {
            flex: 1;
            background: var(--bg2);
            border: 1px solid var(--border);
            color: var(--fg);
            padding: 0.75rem;
            border-radius: 8px;
            outline: none;
        }
        #user-input:focus { border-color: var(--accent); }
    </style>
</head>
<body>

<!-- Sidebar -->
<aside class="sidebar">
  <div class="sidebar-logo"><img src="<?= basePath('/images/basira-logo.png') ?>"></div>
  <nav class="sidebar-nav">
    <div class="sidebar-section">user panel</div>
    <a href="dashboard.php" class="nav-link active">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
      Dashboard
    </a>
    <a href="search.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
      Search Products
    </a>
    <a href="analysis.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 19v-6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2zm0 0V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v10m-6 0a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2m0 0V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v14a2 2 0 0 0-2 2h-2a2 2 0 0 1-2-2z"/></svg>
      Product Analysis
    </a>
   
    <a href="ai-assistant.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M8 10c0-2.209 1.791-4 4-4s4 1.791 4 4v4a4 4 0 0 1-8 0v-4z"/><path d="M12 18v3"/><path d="M9 21h6"/></svg>
      AI Assistant
    </a>
    <a href="feedback.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
    Help
    </a>
    <a href="favourite.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M4.318 6.318a4.5 4.5 0 0 1 6.364 0L12 7.636l1.318-1.318a4.5 4.5 0 1 1 6.364 6.364L12 21l-7.682-7.682a4.5 4.5 0 0 1 0-6.364z"/></svg>
      Favourites
    </a>
    <div class="sidebar-section" style="margin-top:0.5rem">Account</div>
    <a href="userprofile.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
      Profile
    </a>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="avatar"><?= htmlspecialchars($initials) ?></div>
      <div>
        <div style="font-size:0.8rem;color:var(--fg);font-weight:500"><?= htmlspecialchars($userName) ?></div>
        <div style="font-size:0.72rem;color:var(--fg3)">Consumer</div>
      </div>
    </div>
  </div>
</aside><!-- Sidebar -->
<aside class="sidebar">
  <div class="sidebar-logo"><img src="<?= basePath('/images/basira-logo.png') ?>"></div>
  <nav class="sidebar-nav">
    <div class="sidebar-section">user panel</div>
    <a href="dashboard.php" class="nav-link active">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
      Dashboard
    </a>
    <a href="search.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
      Search Products
    </a>
    <a href="analysis.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 19v-6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2zm0 0V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v10m-6 0a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2m0 0V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v14a2 2 0 0 0-2 2h-2a2 2 0 0 1-2-2z"/></svg>
      Product Analysis
    </a>
   
    <a href="ai-assistant.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M8 10c0-2.209 1.791-4 4-4s4 1.791 4 4v4a4 4 0 0 1-8 0v-4z"/><path d="M12 18v3"/><path d="M9 21h6"/></svg>
      AI Assistant
    </a>
    <a href="feedback.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
      Feedback
    </a>
    <a href="favourite.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M4.318 6.318a4.5 4.5 0 0 1 6.364 0L12 7.636l1.318-1.318a4.5 4.5 0 1 1 6.364 6.364L12 21l-7.682-7.682a4.5 4.5 0 0 1 0-6.364z"/></svg>
      Favourites
    </a>

    <a href="help.php" class="nav-link">
    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <circle cx="12" cy="12" r="10"/>
        <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/>
        <line x1="12" y1="17" x2="12.01" y2="17"/>
    </svg>
    Help
</a>
    <div class="sidebar-section" style="margin-top:0.5rem">Account</div>
    <a href="userprofile" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
      Profile
    </a>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="avatar"><?= htmlspecialchars($initials) ?></div>
      <div>
        <div style="font-size:0.8rem;color:var(--fg);font-weight:500"><?= htmlspecialchars($userName) ?></div>
        <div style="font-size:0.72rem;color:var(--fg3)">Consumer</div>
      </div>
    </div>
  </div>
</aside>
<div class="main">
    <header class="topbar">
        <span class="topbar-title">AI Health Assistant</span>
        <div class="avatar"><?= htmlspecialchars($initials) ?></div>
    </header>

    <div class="page-content">
        <div class="chat-container">
            <div id="chat-messages">
                <div class="msg msg-ai">Hello <?= htmlspecialchars($userName) ?>! How can I help you with your product health and sustainability questions today?</div>
            </div>
            
            <div class="chat-input-area">
                <input type="text" id="user-input" placeholder="Ask about ingredients, allergens..." autocomplete="off">
                <button class="btn btn-primary" id="send-btn">Send</button>
            </div>
        </div>
    </div>
</div>

<script>
const chatBox = document.getElementById('chat-messages');
const userInput = document.getElementById('user-input');
const sendBtn = document.getElementById('send-btn');

async function sendMessage() {
    const text = userInput.value.trim();
    if (!text) return;

    // Append User Message
    appendMessage('user', text);
    userInput.value = '';

    try {
        const response = await fetch('<?= basePath("/pages/user/api/api-groq-handler.php") ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ message: text })
        });
        const data = await response.json();
        appendMessage('ai', data.reply);
    } catch (e) {
        appendMessage('ai', "Sorry, I'm having trouble connecting right now.");
    }
}

function appendMessage(role, text) {
    const div = document.createElement('div');
    div.className = `msg msg-${role}`;
    div.innerText = text;
    chatBox.appendChild(div);
    chatBox.scrollTop = chatBox.scrollHeight;
}

sendBtn.addEventListener('click', sendMessage);
userInput.addEventListener('keypress', (e) => { if(e.key === 'Enter') sendMessage(); });
</script>
</body>
</html>
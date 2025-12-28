<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Tax Collector - Customer Support</title>
	<link rel="preconnect" href="https://fonts.googleapis.com">
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
	<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
	<meta name="description" content="Contact customer support via live chat.">
	<style>
		:root {
			--chat-primary: #22c55e;
			--chat-primary-hover: #16a34a;
			--chat-header-bg: #f8fafc;
			--chat-border: #e5e7eb;
			--chat-bg: #ffffff;
			--chat-surface: #f9fafb;
			--text-muted: #6b7280;
			--text-strong: #0f172a;
		}

		* {
			box-sizing: border-box;
		}

		body {
			margin: 0;
			font-family: "Inter", system-ui, -apple-system, Segoe UI, Roboto, Arial, "Helvetica Neue", sans-serif;
		}

		.live-chat-widget {
			position: fixed;
			left: 50%;
			transform: translateX(-50%);
			bottom: 40px;
			z-index: 9999;
			display: flex;
			flex-direction: column;
			align-items: flex-end;
			gap: 10px;
		}

		.chat-toggle-btn {
			width: 56px;
			height: 56px;
			border-radius: 50%;
			border: none;
			background: var(--chat-primary);
			color: #fff;
			cursor: pointer;
			box-shadow: 0 10px 24px rgba(34, 197, 94, 0.25);
			position: relative;
			display: none;
			/* keep hidden since window is visible by default */
			transition: transform .15s ease, box-shadow .2s ease;
		}

		.chat-toggle-btn:hover {
			transform: translateY(-1px);
			box-shadow: 0 14px 30px rgba(34, 197, 94, .28);
		}

		.chat-toggle-btn:active {
			transform: translateY(0);
		}

		.chat-toggle-btn .chat-badge {
			position: absolute;
			top: -6px;
			right: -6px;
			min-width: 18px;
			height: 18px;
			padding: 0 4px;
			border-radius: 999px;
			background: #ef4444;
			color: #fff;
			font-size: 11px;
			display: inline-flex;
			align-items: center;
			justify-content: center;
			border: 2px solid #fff;
		}

		.chat-window {
			width: 420px;
			max-width: calc(100vw - 24px);
			background: var(--chat-bg);
			border: 1px solid var(--chat-border);
			border-radius: 16px;
			overflow: hidden;
			box-shadow: 0 28px 64px rgba(2, 6, 23, 0.18);
			backdrop-filter: saturate(120%) blur(2px);
			transition: box-shadow .25s ease, transform .2s ease;
		}

		.chat-header {
			display: flex;
			align-items: center;
			justify-content: space-between;
			padding: 12px 14px;
			background: linear-gradient(180deg, #f8fafc, #ffffff);
			border-bottom: 1px solid var(--chat-border);
		}

		.chat-header-info {
			display: flex;
			align-items: center;
			gap: 10px;
		}

		.chat-header-info h4 {
			margin: 0;
			font-size: 15px;
			font-weight: 800;
			letter-spacing: 0.1px;
			color: var(--text-strong);
		}

		.chat-status {
			display: inline-flex;
			align-items: center;
			gap: 6px;
			font-size: 12px;
			color: #065f46;
			background: #ecfdf5;
			border: 1px solid #a7f3d0;
			border-radius: 999px;
			padding: 3px 8px;
		}

		.chat-status.online::before {
			content: "";
			display: inline-block;
			width: 7px;
			height: 7px;
			border-radius: 50%;
			background: #10b981;
			margin-right: 0;
			transform: translateY(0);
			box-shadow: 0 0 0 0 rgba(16, 185, 129, .7);
			animation: chat-pulse 1.6s infinite;
		}

		.chat-close-btn {
			background: transparent;
			border: none;
			cursor: pointer;
			color: #374151;
			padding: 8px;
			border-radius: 8px;
		}

		.chat-close-btn:hover {
			background: #eef2f7;
		}

		.chat-messages {
			max-height: 380px;
			min-height: 240px;
			padding: 12px;
			overflow-y: auto;
			background: var(--chat-surface);
			scrollbar-width: thin;
			scrollbar-color: #cbd5e1 transparent;
		}

		.chat-messages::-webkit-scrollbar {
			width: 10px;
		}

		.chat-messages::-webkit-scrollbar-track {
			background: transparent;
		}

		.chat-messages::-webkit-scrollbar-thumb {
			background: #cbd5e1;
			border-radius: 8px;
		}

		.chat-message {
			display: flex;
			align-items: flex-start;
			gap: 10px;
			margin-bottom: 12px;
			animation: chat-pop .18s ease-out;
		}

		.chat-message .message-avatar {
			flex: 0 0 28px;
			width: 28px;
			height: 28px;
			border-radius: 50%;
			background: #e0e7ff;
			color: #3730a3;
			display: inline-flex;
			align-items: center;
			justify-content: center;
			font-size: 12px;
			font-weight: 700;
			box-shadow: 0 4px 10px rgba(30, 64, 175, .12);
		}

		.chat-message .message-content {
			background: #fff;
			border: 1px solid var(--chat-border);
			border-radius: 12px;
			padding: 8px 10px;
			max-width: 80%;
			box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
			transition: transform .12s ease;
		}

		.chat-message .message-content p {
			margin: 0;
			font-size: 14px;
			color: #111827;
		}

		.chat-message .message-time {
			display: inline-block;
			margin-top: 4px;
			font-size: 11px;
			color: var(--text-muted);
		}

		/* outgoing alignment (if you add .user on message) */
		.chat-message.user {
			flex-direction: row-reverse;
			/* avatar on the right for user messages */
		}

		.chat-message.user .message-content {
			background: #dcfce7;
			border-color: #bbf7d0;
		}

		.chat-input-area {
			display: flex;
			align-items: center;
			gap: 8px;
			padding: 10px;
			border-top: 1px solid var(--chat-border);
			background: #fff;
			justify-content: flex-end;
		}

		#chatInput {
			flex: 1;
			height: 40px;
			border-radius: 10px;
			border: 1px solid var(--chat-border);
			padding: 0 12px;
			font-size: 14px;
			outline: none;
			max-width: 360px;
			transition: border-color .15s ease, box-shadow .15s ease;
		}

		#chatInput:focus {
			border-color: #94a3b8;
			box-shadow: 0 0 0 4px rgba(148, 163, 184, .18);
		}

		.chat-send-btn {
			height: 44px;
			min-width: 80px;
			border-radius: 10px;
			border: none;
			background: var(--chat-primary);
			color: #fff;
			cursor: pointer;
			padding: 0 14px;
			font-weight: 600;
			box-shadow: 0 8px 20px rgba(34, 197, 94, .25);
			transition: transform .12s ease, box-shadow .2s ease, background .15s ease;
		}

		.chat-send-btn:hover {
			background: var(--chat-primary-hover);
		}

		.chat-send-btn:active {
			transform: translateY(1px);
			box-shadow: 0 4px 12px rgba(34, 197, 94, .22);
		}

		@media (max-width: 480px) {
			.chat-window {
				width: 96vw;
				right: 2vw;
			}
		}

		@keyframes chat-pulse {
			0% {
				box-shadow: 0 0 0 0 rgba(16, 185, 129, .6);
			}

			70% {
				box-shadow: 0 0 0 10px rgba(16, 185, 129, 0);
			}

			100% {
				box-shadow: 0 0 0 0 rgba(16, 185, 129, 0);
			}
		}

		@keyframes chat-pop {
			0% {
				opacity: 0;
				transform: translateY(4px) scale(0.98);
			}

			100% {
				opacity: 1;
				transform: translateY(0) scale(1);
			}
		}
	</style>
</head>

<body>
	<!-- Live Chat Widget -->
	<?php include 'sidebar.php'; ?>
	<div class="live-chat-widget" id="liveChatWidget">
		<button class="chat-toggle-btn" id="chatToggleBtn" aria-label="Open live chat">
			<i class="fas fa-comments"></i>
			<span class="chat-badge">1</span>
		</button>

		<div class="chat-window" id="chatWindow">
			<div class="chat-header">
				<div class="chat-header-info">
					<i class="fas fa-headset"></i>
					<div>
						<h4>Live Support</h4>
						<span class="chat-status online">Online</span>
					</div>
				</div>
				<button class="chat-close-btn" id="chatCloseBtn" aria-label="Close chat">
					<i class="fas fa-times"></i>
				</button>
			</div>

			<div class="chat-messages" id="chatMessages">
				<div class="chat-message bot" id="chatGreeting">
					<div class="message-avatar">S</div>
					<div class="message-content">
						<p>Hello! How can I help you today?</p>
						<span class="message-time">Just now</span>
					</div>
				</div>
			</div>

			<div class="chat-input-area">
				<input type="text" id="chatInput" placeholder="Type your message..." autocomplete="off">
				<button class="chat-send-btn" id="chatSendBtn" aria-label="Send message">
					<i class="fas fa-paper-plane"></i>
				</button>
			</div>
		</div>
		
	</div>
</body>
<script src="admin_chat.js"></script>
<script>
	// Lightweight widget wiring (safe even if admin_chat.js is present)
	document.addEventListener('DOMContentLoaded', function () {
		var chatWindow = document.getElementById('chatWindow');
		var toggleBtn = document.getElementById('chatToggleBtn');
		var closeBtn = document.getElementById('chatCloseBtn');
		var sendBtn = document.getElementById('chatSendBtn');
		var inputEl = document.getElementById('chatInput');
		var messagesEl = document.getElementById('chatMessages');

		if (toggleBtn && chatWindow) toggleBtn.addEventListener('click', function () { chatWindow.style.display = 'block'; });
		if (closeBtn && chatWindow) closeBtn.addEventListener('click', function () { chatWindow.style.display = 'none'; });

		var supportId = null;
		async function ensureSupportId() {
			if (supportId) return supportId;
			try {
				var res = await fetch('config/get_staff.php', { credentials: 'same-origin' });
				var list = await res.json();
				if (Array.isArray(list) && list.length) {
					supportId = list[0]._id || null;
				}
			} catch (e) { }
			return supportId;
		}

		function scrollToBottom() {
			if (messagesEl) messagesEl.scrollTop = messagesEl.scrollHeight;
		}

		function renderMessages(list, me) {
			if (!messagesEl) return;
			messagesEl.innerHTML = '';
			for (var i = 0; i < list.length; i++) {
				var m = list[i];
				var mine = (m.from === me);
				var row = document.createElement('div');
				row.className = 'chat-message ' + (mine ? 'user' : 'bot');
				var avatar = document.createElement('div');
				avatar.className = 'message-avatar';
				avatar.textContent = mine ? 'U' : 'S';
				var content = document.createElement('div');
				content.className = 'message-content';
				var p = document.createElement('p');
				p.textContent = m.text || '';
				var t = document.createElement('span');
				t.className = 'message-time';
				try {
					var dt = m.createdAt ? new Date(m.createdAt) : null;
					t.textContent = dt ? dt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '';
				} catch (e) { t.textContent = ''; }
				content.appendChild(p);
				content.appendChild(t);
				row.appendChild(avatar);
				row.appendChild(content);
				messagesEl.appendChild(row);
			}
			scrollToBottom();
		}

		async function fetchMessages() {
			try {
				var res = await fetch('config/chat_fetch.php', { credentials: 'same-origin' });
				var payload = await res.json();
				if (!(payload && payload.success)) return;
				var list = payload.messages || [];
				// senderType comes from API: 'user' or 'staff'
				var meType = 'user';
				// Map to simplified shape expected by renderer
				var mapped = list.map(function (m) {
					return { text: m.message || '', createdAt: m.createdAt, fromType: m.senderType };
				});
				// Adjust renderer to use meType and preserve greeting
				if (!messagesEl) return;
				var greeting = document.getElementById('chatGreeting');
				messagesEl.innerHTML = '';
				if (greeting) {
					messagesEl.appendChild(greeting.cloneNode(true));
				}
				for (var i = 0; i < mapped.length; i++) {
					var m = mapped[i];
					var mine = (m.fromType === meType);
					var row = document.createElement('div');
					row.className = 'chat-message ' + (mine ? 'user' : 'bot');
					var avatar = document.createElement('div');
					avatar.className = 'message-avatar';
					avatar.textContent = mine ? 'U' : 'S';
					var content = document.createElement('div');
					content.className = 'message-content';
					var p = document.createElement('p');
					p.textContent = m.text || '';
					var t = document.createElement('span');
					t.className = 'message-time';
					t.textContent = (m.createdAt || '').slice(11, 16);
					content.appendChild(p);
					content.appendChild(t);
					row.appendChild(avatar);
					row.appendChild(content);
					messagesEl.appendChild(row);
				}
				scrollToBottom();
			} catch (e) { }
		}

		async function sendMessage() {
			if (!inputEl || !sendBtn) return;
			var text = (inputEl.value || '').trim();
			if (!text) return;

			sendBtn.disabled = true;
			try {
				// Let backend resolve chat and user; no need for staff id here
				var res = await fetch('config/chat_send.php', {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					credentials: 'same-origin',
					body: 'message=' + encodeURIComponent(text)
				});
				if (!res.ok) {
					throw new Error('Send failed: ' + res.status);
				}
				// Optimistic render of my message
				(function () {
					if (!messagesEl) return;
					var row = document.createElement('div');
					row.className = 'chat-message user';
					var avatar = document.createElement('div');
					avatar.className = 'message-avatar';
					avatar.textContent = 'U';
					var content = document.createElement('div');
					content.className = 'message-content';
					var p = document.createElement('p');
					p.textContent = text;
					var t = document.createElement('span');
					t.className = 'message-time';
					var d = new Date();
					t.textContent = d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
					content.appendChild(p); content.appendChild(t);
					row.appendChild(avatar); row.appendChild(content);
					messagesEl.appendChild(row);
					scrollToBottom();
				})();
				inputEl.value = '';
				// reload messages from server to stay in sync
				await fetchMessages();
			} catch (e) {
				console.error(e);
				alert('Failed to send message.');
			} finally {
				sendBtn.disabled = false;
				inputEl.focus();
			}
		}

		if (sendBtn) sendBtn.addEventListener('click', function (e) { e.preventDefault(); sendMessage(); });
		if (inputEl) inputEl.addEventListener('keydown', function (e) {
			if (e.key === 'Enter') { e.preventDefault(); sendMessage(); }
		});

		// initial load + polling
		fetchMessages();
		setInterval(fetchMessages, 3000);
	});
</script>

</html>
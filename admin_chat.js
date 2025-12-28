// Admin Chat JavaScript

let currentChatId = null;
let chatPollInterval = null;
let lastMessageId = null;

document.addEventListener('DOMContentLoaded', function() {
    
    const isAdminUI = !!document.getElementById('chatList');
    if (!isAdminUI) {
        return;
    }

    const chatList = document.getElementById('chatList');
    const chatPlaceholder = document.getElementById('chatPlaceholder');
    const chatWindow = document.getElementById('chatWindow');
    const messagesContainer = document.getElementById('messagesContainer');
    const messageInput = document.getElementById('messageInput');
    const sendBtn = document.getElementById('sendBtn');
    const statusFilter = document.getElementById('statusFilter');
    const assignBtn = document.getElementById('assignBtn');
    const closeChatBtn = document.getElementById('closeChatBtn');
    const assignModal = document.getElementById('assignModal');
    const closeModal = document.getElementById('closeModal');
    const staffSelect = document.getElementById('staffSelect');
    const confirmAssign = document.getElementById('confirmAssign');
    const cancelAssign = document.getElementById('cancelAssign');

    // Load chats list
    async function loadChats() {
        try {
            const status = statusFilter.value;
            const url = status 
                ? `../api/chat_list.php?status=${status}`
                : '../api/chat_list.php';
            
            const response = await fetch(url);
            const data = await response.json();
            
            if (data.success) {
                renderChatList(data.chats);
            }
        } catch (error) {
            console.error('Error loading chats:', error);
            chatList.innerHTML = '<div class="loading">Error loading chats</div>';
        }
    }

    // Render chat list
    function renderChatList(chats) {
        if (chats.length === 0) {
            chatList.innerHTML = '<div class="loading">No chats found</div>';
            return;
        }

        chatList.innerHTML = chats.map(chat => {
            const statusClass = chat.status || 'pending';
            const time = new Date(chat.updatedAt).toLocaleTimeString('en-US', { 
                hour: '2-digit', 
                minute: '2-digit' 
            });
            
            return `
                <div class="chat-item" data-chat-id="${chat.id}" data-user-id="${chat.userId}">
                    <div class="chat-item-header">
                        <span class="chat-item-user">${escapeHtml(chat.userName)}</span>
                        <span class="chat-item-time">${time}</span>
                    </div>
                    <div class="chat-item-preview">${escapeHtml(chat.userEmail)}</div>
                    <div class="chat-item-footer">
                        <span class="chat-item-status ${statusClass}">${statusClass}</span>
                        ${chat.assignedToName ? `<span class="chat-item-assigned">Assigned to: ${escapeHtml(chat.assignedToName)}</span>` : ''}
                    </div>
                </div>
            `;
        }).join('');

        // Add click handlers
        document.querySelectorAll('.chat-item').forEach(item => {
            item.addEventListener('click', function() {
                const chatId = this.dataset.chatId;
                selectChat(chatId);
                
                // Update active state
                document.querySelectorAll('.chat-item').forEach(i => i.classList.remove('active'));
                this.classList.add('active');
            });
        });
    }

    // Select chat
    async function selectChat(chatId) {
        currentChatId = chatId;
        chatPlaceholder.style.display = 'none';
        chatWindow.style.display = 'flex';
        
        await loadChatMessages(chatId);
        await loadChatDetails(chatId);
        startMessagePolling();
    }

    // Load chat messages
    async function loadChatMessages(chatId) {
        try {
            const response = await fetch(`../api/chat_get.php?chatId=${chatId}`);
            const data = await response.json();
            
            if (data.success) {
                messagesContainer.innerHTML = '';
                lastMessageId = null;
                
                if (data.messages && data.messages.length > 0) {
                    data.messages.forEach(msg => {
                        addMessageToUI(msg.message, msg.senderType, msg.createdAt);
                        lastMessageId = msg.id;
                    });
                }
            }
        } catch (error) {
            console.error('Error loading messages:', error);
        }
    }

    // Load chat details
    async function loadChatDetails(chatId) {
        try {
            const response = await fetch(`../api/chat_get.php?chatId=${chatId}`);
            const data = await response.json();
            
            if (data.success && data.chat) {
                const chat = data.chat;
                document.getElementById('userName').textContent = 'Loading...';
                document.getElementById('chatStatus').textContent = chat.status || 'pending';
                document.getElementById('chatStatus').className = `chat-status ${chat.status || 'pending'}`;
                
                // Get user info from chat list
                const chatItem = document.querySelector(`[data-chat-id="${chatId}"]`);
                if (chatItem) {
                    const userName = chatItem.querySelector('.chat-item-user').textContent;
                    const userEmail = chatItem.querySelector('.chat-item-preview').textContent;
                    document.getElementById('userName').textContent = userName;
                    document.getElementById('userAvatar').textContent = userName.charAt(0).toUpperCase();
                }
            }
        } catch (error) {
            console.error('Error loading chat details:', error);
        }
    }

    // Add message to UI
    function addMessageToUI(text, senderType, timestamp) {
        const messageDiv = document.createElement('div');
        messageDiv.className = `message ${senderType}`;
        
        const avatar = document.createElement('div');
        avatar.className = 'message-avatar';
        avatar.textContent = senderType === 'staff' ? 'S' : 'U';
        
        const content = document.createElement('div');
        content.className = 'message-content';
        
        const messageText = document.createElement('p');
        messageText.className = 'message-text';
        messageText.textContent = text;
        
        const messageTime = document.createElement('span');
        messageTime.className = 'message-time';
        if (timestamp) {
            const date = new Date(timestamp);
            messageTime.textContent = date.toLocaleTimeString('en-US', { 
                hour: '2-digit', 
                minute: '2-digit' 
            });
        }
        
        content.appendChild(messageText);
        content.appendChild(messageTime);
        messageDiv.appendChild(avatar);
        messageDiv.appendChild(content);
        
        messagesContainer.appendChild(messageDiv);
        messagesContainer.scrollTop = messagesContainer.scrollHeight;
    }

    // Send message
    async function sendMessage() {
        const message = messageInput.value.trim();
        if (!message || !currentChatId) return;

        sendBtn.disabled = true;
        
        try {
            const response = await fetch('../api/chat_send.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    message: message,
                    chatId: currentChatId,
                    senderType: 'staff'
                })
            });

            const data = await response.json();
            
            if (data.success) {
                addMessageToUI(data.message.message, 'staff', data.message.createdAt);
                messageInput.value = '';
                lastMessageId = data.messageId;
                loadChats(); // Refresh chat list
            } else {
                alert('Failed to send message: ' + (data.error || 'Unknown error'));
            }
        } catch (error) {
            console.error('Error sending message:', error);
            alert('Failed to send message. Please try again.');
        } finally {
            sendBtn.disabled = false;
            messageInput.focus();
        }
    }

    // Start polling for new messages
    function startMessagePolling() {
        if (chatPollInterval) {
            clearInterval(chatPollInterval);
        }
        
        chatPollInterval = setInterval(async () => {
            if (!currentChatId) return;
            
            try {
                const response = await fetch(`../api/chat_get.php?chatId=${currentChatId}`);
                const data = await response.json();
                
                if (data.success && data.messages) {
                    const newMessages = data.messages.filter(msg => {
                        return !lastMessageId || msg.id !== lastMessageId;
                    });
                    
                    newMessages.forEach(msg => {
                        addMessageToUI(msg.message, msg.senderType, msg.createdAt);
                        lastMessageId = msg.id;
                    });
                    
                    if (newMessages.length > 0) {
                        loadChats(); // Refresh chat list
                    }
                }
            } catch (error) {
                console.error('Error polling messages:', error);
            }
        }, 3000);
    }

    // Stop polling
    function stopMessagePolling() {
        if (chatPollInterval) {
            clearInterval(chatPollInterval);
            chatPollInterval = null;
        }
    }

    // Load staff list for assignment
    async function loadStaffList() {
        try {
            const response = await fetch('../config/get_staff.php');
            const staff = await response.json();
            
            staffSelect.innerHTML = '<option value="">Select staff member...</option>';
            staff.forEach(s => {
                const option = document.createElement('option');
                option.value = s._id;
                option.textContent = `${s.staffName} (${s.staffRole})`;
                staffSelect.appendChild(option);
            });
        } catch (error) {
            console.error('Error loading staff:', error);
        }
    }

    // Assign chat
    async function assignChat() {
        const staffId = staffSelect.value;
        if (!staffId || !currentChatId) return;

        try {
            const staffOption = staffSelect.options[staffSelect.selectedIndex];
            const staffName = staffOption.textContent.split(' (')[0];
            
            const response = await fetch('../api/chat_assign.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    chatId: currentChatId,
                    staffId: staffId,
                    staffName: staffName
                })
            });

            const data = await response.json();
            
            if (data.success) {
                assignModal.classList.remove('active');
                loadChats();
                loadChatDetails(currentChatId);
                alert('Chat assigned successfully!');
            } else {
                alert('Failed to assign chat: ' + (data.error || 'Unknown error'));
            }
        } catch (error) {
            console.error('Error assigning chat:', error);
            alert('Failed to assign chat. Please try again.');
        }
    }

    // Utility function
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    // Event listeners
    sendBtn.addEventListener('click', sendMessage);
    
    messageInput.addEventListener('keypress', function(e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage();
        }
    });

    statusFilter.addEventListener('change', loadChats);

    assignBtn.addEventListener('click', function() {
        if (!currentChatId) return;
        assignModal.classList.add('active');
        loadStaffList();
    });

    closeModal.addEventListener('click', function() {
        assignModal.classList.remove('active');
    });

    cancelAssign.addEventListener('click', function() {
        assignModal.classList.remove('active');
    });

    confirmAssign.addEventListener('click', assignChat);

    closeChatBtn.addEventListener('click', function() {
        if (!currentChatId) return;
        if (confirm('Are you sure you want to close this chat?')) {
            // Update chat status to closed
            // You can add an API endpoint for this or use chat_assign.php
            stopMessagePolling();
            currentChatId = null;
            chatWindow.style.display = 'none';
            chatPlaceholder.style.display = 'flex';
            loadChats();
        }
    });

    // Close modal on outside click
    assignModal.addEventListener('click', function(e) {
        if (e.target === assignModal) {
            assignModal.classList.remove('active');
        }
    });

    // Initial load
    loadChats();
    loadStaffList();

    // Cleanup on page unload
    window.addEventListener('beforeunload', function() {
        stopMessagePolling();
    });
});



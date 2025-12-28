<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Chat - Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/live_chat.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php 
            require '../component/require.php';   
            include '../reuse/sidebarPage.php'; 
        ?>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Header -->
            <header class="header">
                <div class="header-left">
                    <button class="menu-toggle">
                        <i class="fas fa-bars"></i>
                    </button>
                    <h1>Live Chat</h1>
                </div>
                
                <div class="header-right">
                <div class="user-profile" id="userProfile">
                        <img id="headerProfileAvatar" class="user-avatar" alt="Profile Picture" />
                        <i class="fas fa-chevron-down dropdown-icon"></i>
                        <div class="user-dropdown" id="userDropdown">
                            <a href="profile.php" class="dropdown-item">
                                <i class="fas fa-user"></i>
                                <span>Profile</span>
                            </a>
                            <div class="dropdown-divider"></div>
                            <div class="dropdown-item logout-item" id="logoutBtn">
                                <i class="fas fa-sign-out-alt"></i>
                                <span>Logout</span>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Live Chat Content -->
            <div class="live-chat-container">
                <!-- Left Panel - Chat List -->
                <div class="chat-sidebar">
                    <div class="chat-header">
                        <h2>Live Chat</h2>
                        <div class="search-container">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" class="search-input" placeholder="Search" id="chatSearch">
                        </div>
                    </div>
                    
                    <div class="chat-tabs">
                        <button class="tab-btn active" data-tab="today">Today</button>
                        <button class="tab-btn" data-tab="history">History</button>
                        <button class="tab-btn" data-tab="unsolved">Unsolved</button>
                    </div>
                    
                    <div class="chat-list" id="chatList">
                    </div>
                </div>

                <div class="chat-main">
                    <div class="chat-conversation" id="chatConversation">
                        <div class="welcome-message" id="welcomeMessage">
                            <div class="welcome-icon">
                                <i class="fas fa-comments"></i>
                            </div>
                            <h3>Welcome to Live Chat</h3>
                            <p>Select a conversation from the left panel to start chatting with customers.</p>
                        </div>
                    </div>
                    
                    <!-- Message Input Area -->
                    <div class="message-input-container" id="messageInputContainer" style="display: none;">
                        <div class="typing-indicator" id="typingIndicator" style="display: none;">
                            <span class="typing-text" id="typingText"></span>
                            <div class="typing-dots">
                                <span></span>
                                <span></span>
                                <span></span>
                            </div>
                        </div>
                        
                        <div class="message-input">
                            <button class="input-btn emoji-btn" id="emojiBtn">
                                <i class="fas fa-smile"></i>
                            </button>
                            <input type="text" class="message-text" placeholder="Type your message..." id="messageInput">
                            <button class="input-btn voice-btn" id="voiceBtn">
                                <i class="fas fa-microphone"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Emoji Picker Modal -->
    <div class="emoji-picker" id="emojiPicker">
        <div class="emoji-grid">
            <span class="emoji" data-emoji="😀">😀</span>
            <span class="emoji" data-emoji="😃">😃</span>
            <span class="emoji" data-emoji="😄">😄</span>
            <span class="emoji" data-emoji="😁">😁</span>
            <span class="emoji" data-emoji="😆">😆</span>
            <span class="emoji" data-emoji="😅">😅</span>
            <span class="emoji" data-emoji="😂">😂</span>
            <span class="emoji" data-emoji="🤣">🤣</span>
            <span class="emoji" data-emoji="😊">😊</span>
            <span class="emoji" data-emoji="😇">😇</span>
            <span class="emoji" data-emoji="🙂">🙂</span>
            <span class="emoji" data-emoji="🙃">🙃</span>
            <span class="emoji" data-emoji="😉">😉</span>
            <span class="emoji" data-emoji="😌">😌</span>
            <span class="emoji" data-emoji="😍">😍</span>
            <span class="emoji" data-emoji="🥰">🥰</span>
            <span class="emoji" data-emoji="😘">😘</span>
            <span class="emoji" data-emoji="😗">😗</span>
            <span class="emoji" data-emoji="😙">😙</span>
            <span class="emoji" data-emoji="😚">😚</span>
            <span class="emoji" data-emoji="😋">😋</span>
            <span class="emoji" data-emoji="😛">😛</span>
            <span class="emoji" data-emoji="😝">😝</span>
            <span class="emoji" data-emoji="😜">😜</span>
            <span class="emoji" data-emoji="🤪">🤪</span>
            <span class="emoji" data-emoji="🤨">🤨</span>
            <span class="emoji" data-emoji="🧐">🧐</span>
            <span class="emoji" data-emoji="🤓">🤓</span>
            <span class="emoji" data-emoji="😎">😎</span>
            <span class="emoji" data-emoji="🤩">🤩</span>
            <span class="emoji" data-emoji="🥳">🥳</span>
            <span class="emoji" data-emoji="😏">😏</span>
            <span class="emoji" data-emoji="😒">😒</span>
            <span class="emoji" data-emoji="😞">😞</span>
            <span class="emoji" data-emoji="😔">😔</span>
            <span class="emoji" data-emoji="😟">😟</span>
            <span class="emoji" data-emoji="😕">😕</span>
            <span class="emoji" data-emoji="🙁">🙁</span>
            <span class="emoji" data-emoji="☹️">☹️</span>
            <span class="emoji" data-emoji="😣">😣</span>
            <span class="emoji" data-emoji="😖">😖</span>
            <span class="emoji" data-emoji="😫">😫</span>
            <span class="emoji" data-emoji="😩">😩</span>
            <span class="emoji" data-emoji="🥺">🥺</span>
            <span class="emoji" data-emoji="😢">😢</span>
            <span class="emoji" data-emoji="😭">😭</span>
            <span class="emoji" data-emoji="😤">😤</span>
            <span class="emoji" data-emoji="😠">😠</span>
            <span class="emoji" data-emoji="😡">😡</span>
            <span class="emoji" data-emoji="🤬">🤬</span>
            <span class="emoji" data-emoji="🤯">🤯</span>
            <span class="emoji" data-emoji="😳">😳</span>
            <span class="emoji" data-emoji="🥵">🥵</span>
            <span class="emoji" data-emoji="🥶">🥶</span>
            <span class="emoji" data-emoji="😱">😱</span>
            <span class="emoji" data-emoji="😨">😨</span>
            <span class="emoji" data-emoji="😰">😰</span>
            <span class="emoji" data-emoji="😥">😥</span>
            <span class="emoji" data-emoji="😓">😓</span>
            <span class="emoji" data-emoji="🤗">🤗</span>
            <span class="emoji" data-emoji="🤔">🤔</span>
            <span class="emoji" data-emoji="🤭">🤭</span>
            <span class="emoji" data-emoji="🤫">🤫</span>
            <span class="emoji" data-emoji="🤥">🤥</span>
            <span class="emoji" data-emoji="😶">😶</span>
            <span class="emoji" data-emoji="😐">😐</span>
            <span class="emoji" data-emoji="😑">😑</span>
            <span class="emoji" data-emoji="😬">😬</span>
            <span class="emoji" data-emoji="🙄">🙄</span>
            <span class="emoji" data-emoji="😯">😯</span>
            <span class="emoji" data-emoji="😦">😦</span>
            <span class="emoji" data-emoji="😧">😧</span>
            <span class="emoji" data-emoji="😮">😮</span>
            <span class="emoji" data-emoji="😲">😲</span>
            <span class="emoji" data-emoji="🥱">🥱</span>
            <span class="emoji" data-emoji="😴">😴</span>
            <span class="emoji" data-emoji="🤤">🤤</span>
            <span class="emoji" data-emoji="😪">😪</span>
            <span class="emoji" data-emoji="😵">😵</span>
            <span class="emoji" data-emoji="🤐">🤐</span>
            <span class="emoji" data-emoji="🥴">🥴</span>
            <span class="emoji" data-emoji="🤢">🤢</span>
            <span class="emoji" data-emoji="🤮">🤮</span>
            <span class="emoji" data-emoji="🤧">🤧</span>
            <span class="emoji" data-emoji="😷">😷</span>
            <span class="emoji" data-emoji="🤒">🤒</span>
            <span class="emoji" data-emoji="🤕">🤕</span>
            <span class="emoji" data-emoji="🤑">🤑</span>
            <span class="emoji" data-emoji="🤠">🤠</span>
            <span class="emoji" data-emoji="😈">😈</span>
            <span class="emoji" data-emoji="👿">👿</span>
            <span class="emoji" data-emoji="👹">👹</span>
            <span class="emoji" data-emoji="👺">👺</span>
            <span class="emoji" data-emoji="🤡">🤡</span>
            <span class="emoji" data-emoji="💩">💩</span>
            <span class="emoji" data-emoji="👻">👻</span>
            <span class="emoji" data-emoji="💀">0</span>
            <span class="emoji" data-emoji="☠️">☠️</span>
            <span class="emoji" data-emoji="👽">👽</span>
            <span class="emoji" data-emoji="👾">👾</span>
            <span class="emoji" data-emoji="🤖">🤖</span>
            <span class="emoji" data-emoji="🎃">🎃</span>
            <span class="emoji" data-emoji="😺">😺</span>
            <span class="emoji" data-emoji="😸">😸</span>
            <span class="emoji" data-emoji="😹">😹</span>
            <span class="emoji" data-emoji="😻">😻</span>
            <span class="emoji" data-emoji="😼">😼</span>
            <span class="emoji" data-emoji="😽">😽</span>
            <span class="emoji" data-emoji="🙀">🙀</span>
            <span class="emoji" data-emoji="😿">😿</span>
            <span class="emoji" data-emoji="😾">😾</span>
        </div>
    </div>

    <script src="../js/script.js"></script>
    <script src="../js/live_chat.js"></script>
    
    <!-- Chat Confirmation Modal -->
    <script>
       
        async function showChatConfirmation(chatId, chat) {
            const customerName = chat.name || 'Taxpayer';
            console.log('Showing SweetAlert for unassigned chat:', chat);
            
            Swal.fire({
                title: 'Accept Chat Request?',
                html: `Do you want to accept this chat request from <strong>${customerName}</strong> and start helping them?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Accept',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#10b981',
                cancelButtonColor: '#6b7280',
                reverseButtons: true
            }).then(async (result) => {
                if (result.isConfirmed) {
                    // User accepted - assign chat to current staff
                    try {
                        // Assign chat via API
                        const response = await fetch('../api/update_chat.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({
                                chatId: chatId,
                                action: 'assign'
                            })
                        });
                        
                        const data = await response.json();
                        if (data.success) {
                            // Update local chat data
                            chat.assignedTo = data.chat.assignedTo;
                            chat.assignedToName = data.chat.assignedToName;
                            chat.sessionState = 'active';
                            chat.status = data.chat.status || 'active';
                            
                            // Update in chatData array
                            const chatIndex = window.chatData.findIndex((c) => c.id === chatId);
                            if (chatIndex !== -1) {
                                window.chatData[chatIndex] = { ...window.chatData[chatIndex], ...chat };
                            }
                            
                            // Refresh chat list to get updated data
                            if (window.fetchChatData) {
                                await window.fetchChatData();
                            }
                            
                            // Get the updated chat from refreshed data
                            const refreshedChat = window.chatData.find((c) => c.id === chatId);
                            if (refreshedChat) {
                                // Update chat object with refreshed data
                                Object.assign(chat, refreshedChat);
                                console.log('Refreshed chat after assignment:', {
                                    id: refreshedChat.id,
                                    assignedTo: refreshedChat.assignedTo,
                                    assignedToType: typeof refreshedChat.assignedTo,
                                    assignedToName: refreshedChat.assignedToName,
                                    sessionState: refreshedChat.sessionState,
                                    currentAdminId: window.currentAdmin?.id,
                                    currentAdminIdType: typeof window.currentAdmin?.id,
                                    idsMatch: String(refreshedChat.assignedTo) === String(window.currentAdmin?.id)
                                });
                            }
                            
                            // Small delay to ensure data is synced
                            await new Promise(resolve => setTimeout(resolve, 100));
                            
                            // Show success message
                            Swal.fire({
                                title: 'Chat Accepted!',
                                text: `You are now helping ${customerName}`,
                                icon: 'success',
                                timer: 2000,
                                showConfirmButton: false
                            });
                            
                            // Proceed to show chat
                            if (window.proceedWithChatSelection) {
                                await window.proceedWithChatSelection(chatId);
                            }
                        } else {
                            throw new Error(data.error || 'Failed to assign chat');
                        }
                    } catch (error) {
                        console.error('Error assigning chat:', error);
                        Swal.fire({
                            title: 'Error',
                            text: 'Failed to accept chat: ' + error.message,
                            icon: 'error',
                            confirmButtonText: 'OK'
                        });
                    }
                }
               
            });
        }
        // Expose to global scope
        window.showChatConfirmation = showChatConfirmation;

        async function proceedWithChatSelection(chatId) {
            
            // Mark this chat as processed (modal shown)
            if (window.shownChatModals) {
                window.shownChatModals.add(chatId);
            }
            
            document.querySelectorAll('.chat-item').forEach((item) => item.classList.remove('active'));
            const selectedItem = document.querySelector(`[data-chat-id="${chatId}"]`);
            if (selectedItem) selectedItem.classList.add('active');

            // Access variables and functions from live_chat.js via window
            let chat = window.chatData.find((c) => c.id === chatId);
            if (!chat) {
                console.error('Chat not found:', chatId);
                return;
            }

            // If chat is not assigned yet, assign it to current staff member
            if (!chat.assignedTo && chat.sessionState === 'pending') {
                try {
                    await window.assignSession(chat);
          
                    await window.fetchChatData();
                    const updatedChatAfterAssign = window.chatData.find((c) => c.id === chatId);
                    if (updatedChatAfterAssign) {
                        chat = updatedChatAfterAssign;
                    }
                } catch (error) {
                    console.error('Failed to assign chat:', error);
                    return;
                }
            }

            
            // Helper function to normalize ID
            function normalizeId(id) {
                if (!id) return null;
                if (typeof id === "object" && id.$oid) return id.$oid;
                return String(id);
            }

            // Helper function to check if chat is assigned to current admin
            function isAssignedToCurrentAdmin(chat) {
                const assignedToStr = normalizeId(chat.assignedTo);
                const currentAdminIdStr = normalizeId(window.currentAdmin?.id);
                return assignedToStr && currentAdminIdStr && (assignedToStr === currentAdminIdStr);
            }

            const assignedToStr = normalizeId(chat.assignedTo);
            const currentAdminIdStr = normalizeId(window.currentAdmin?.id);
            const isAssignedToMe = isAssignedToCurrentAdmin(chat);
            const currentRole = window.currentAdmin?.role || '';
            const fullAccessRoles = ["Director", "System Administrator"];
            const hasFullAccess = fullAccessRoles.includes(currentRole);

            console.log('Chat assignment check:', {
                assignedTo: chat.assignedTo,
                assignedToStr: assignedToStr,
                currentAdminId: window.currentAdmin?.id,
                currentAdminIdStr: currentAdminIdStr,
                isAssignedToMe: isAssignedToMe,
                sessionState: chat.sessionState,
                status: chat.status,
                currentRole: currentRole,
                hasFullAccess: hasFullAccess
            });

            // Access control: Check if chat is solved/closed
            const isSolved = chat.status === 'solved' || chat.status === 'closed' || chat.sessionState === 'solved' || chat.sessionState === 'closed';
            
            if (isAssignedToMe || hasFullAccess) {
                console.log('Chat accessible - assigned to current admin or has full access');
            } else {
                console.warn('Chat NOT accessible:', {
                    assignedTo: chat.assignedTo,
                    assignedToStr: assignedToStr,
                    currentAdmin: window.currentAdmin?.id,
                    currentAdminIdStr: currentAdminIdStr,
                    sessionState: chat.sessionState,
                    status: chat.status,
                    isSolved: isSolved,
                    assignedToName: chat.assignedToName
                });
                
                // If chat is solved/closed and not assigned to current admin (and not Director/Admin), deny access
                if (isSolved) {
                    Swal.fire({
                        title: 'Access Denied',
                        html: `This chat was handled by <strong>${chat.assignedToName || 'another staff member'}</strong>.<br><br>Only the staff member who handled this chat can view it.`,
                        icon: 'warning',
                        confirmButtonText: 'OK'
                    });
                    return;
                }
                
                // If chat is unsolved and assigned to someone else, deny access
                if (!isSolved && chat.assignedTo && chat.sessionState === 'active') {
                    Swal.fire({
                        title: 'Access Denied',
                        html: `This chat is assigned to <strong>${chat.assignedToName || 'another staff member'}</strong>.<br><br>Only the assigned staff member can access unsolved chats.`,
                        icon: 'warning',
                        confirmButtonText: 'OK'
                    });
                    return;
                } else if (chat.sessionState === 'pending' && !chat.assignedTo) {
                    // Still pending and not assigned - shouldn't happen after assignment
                    console.warn('Chat still pending and not assigned');
                    return;
                }
            }

            // Update currentChat
            window.currentChat = chat;

            // Show loading state
            const welcomeMsg = document.getElementById('welcomeMessage');
            const msgInputContainer = document.getElementById('messageInputContainer');
            const chatConv = document.getElementById('chatConversation');
            if (welcomeMsg) welcomeMsg.style.display = 'none';
            if (msgInputContainer) msgInputContainer.style.display = 'block';
            if (chatConv) chatConv.innerHTML = '<div style="text-align:center;padding:20px;">Loading messages...</div>';

            // Fetch messages from API
            let messages = [];
            try {
                console.log('Fetching messages for chatId:', chatId);
                if (window.fetchChatMessages) {
                    messages = await window.fetchChatMessages(chatId);
                    console.log('Fetched messages:', messages);
                } else {
                    console.error('fetchChatMessages not found on window');
                    throw new Error('fetchChatMessages function not available');
                }
            } catch (error) {
                console.error('Error fetching messages:', error);
                if (window.showNotification) {
                    window.showNotification('Failed to load messages: ' + error.message, 'error');
                }
                return;
            }
            
            // Get the updated chat object from chatData array
            const updatedChat = window.chatData.find((c) => c.id === chatId) || chat;
            updatedChat.messages = messages;
            
            // Ensure assignedToName is set
            if (updatedChat.assignedTo && !updatedChat.assignedToName) {
                updatedChat.assignedToName = window.currentAdmin.name;
            }
            
            window.currentChat = updatedChat;
            
            // Debug log to verify assignment
            console.log('Rendering session controls with chat:', {
                id: updatedChat.id,
                assignedTo: updatedChat.assignedTo,
                assignedToName: updatedChat.assignedToName,
                sessionState: updatedChat.sessionState
            });

            // Render UI using the updated chat object
            console.log('Rendering UI for chat:', updatedChat.id);
            if (window.renderSessionControls) {
                window.renderSessionControls(updatedChat);
            } else {
                console.error('renderSessionControls not found');
            }
            if (window.connectToCustomer) {
                window.connectToCustomer(updatedChat);
            } else {
                console.error('connectToCustomer not found');
            }
            if (window.renderMessages) {
                window.renderMessages(updatedChat.messages);
            } else {
                console.error('renderMessages not found');
            }

            // Mark as read
            updatedChat.unread = 0;
            window.renderChatList();

            window.logEvent('opened', chat.id, { by: window.currentAdmin.id });
        }
        // Expose to global scope
        window.proceedWithChatSelection = proceedWithChatSelection;
    </script>
</body>
</html>

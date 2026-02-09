<?php
// Fetch connected providers and models from OpenCode server
$opencode = getenv('OPENCODE_URL');
if (!$opencode) {
    $opencode = 'http://127.0.0.1:4096';
}
$opencode = rtrim($opencode, '/');
$providerJson = @file_get_contents($opencode . '/provider');
$models = array();
$defaultProvider = '';
$defaultModel = '';

if ($providerJson !== false) {
    $providerData = json_decode($providerJson, true);
    if ($providerData && isset($providerData['all']) && isset($providerData['connected'])) {
        $connected = array_flip($providerData['connected']);
        foreach ($providerData['all'] as $provider) {
            if (!isset($connected[$provider['id']])) continue;
            if (!isset($provider['models']) || !is_array($provider['models'])) continue;
            $providerID = $provider['id'];
            $providerName = isset($provider['name']) ? $provider['name'] : $providerID;
            foreach ($provider['models'] as $modelKey => $model) {
                $modelID = isset($model['id']) ? $model['id'] : $modelKey;
                $modelName = isset($model['name']) ? $model['name'] : $modelID;
                $models[] = array(
                    'providerID' => $providerID,
                    'providerName' => $providerName,
                    'modelID' => $modelID,
                    'modelName' => $modelName,
                    'value' => $providerID . '/' . $modelID,
                    'label' => $providerName . ' - ' . $modelName,
                );
            }
        }
        // Set default to anthropic/claude-haiku-4-5 if available
        if (isset($providerData['default']['anthropic'])) {
            $defaultProvider = 'anthropic';
            $defaultModel = $providerData['default']['anthropic'];
        }
    }
}

// Sort models by provider name, then model name
usort($models, function($a, $b) {
    $cmp = strcmp($a['providerName'], $b['providerName']);
    if ($cmp !== 0) return $cmp;
    return strcmp($a['modelName'], $b['modelName']);
});
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Chat</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: Arial, sans-serif;
            background-color: #f5f5f5;
            padding: 0;
            padding-top: 25px;
            padding-bottom: 110px;
            line-height: 1.6;
        }
        
        .container {

        }
        
        h1 {
            color: #333;
            margin-bottom: 20px;
            font-size: 24px;
        }
        
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #555;
        }
        
         button {
             background-color: #4CAF50;
             color: white;
             padding: 6px 12px;
             border: none;
             border-radius: 0;
             cursor: pointer;
             font-size: 13px;
             margin: 0;

         }
        
        button:hover {
            background-color: #45a049;
        }
        
        button:disabled {
            background-color: #cccccc;
            cursor: not-allowed;
        }
        
        .status {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            margin: 0;
            padding: 3px 8px;
            border-radius: 0;
            font-size: 12px;
            z-index: 1000;
        }
        
        .status.info {
            background-color: #e3f2fd;
            color: #1976d2;
            border: 1px solid #90caf9;
        }
        
        .status.success {
            background-color: #e8f5e9;
            color: #388e3c;
            border: 1px solid #81c784;
        }
        
        .status.error {
            background-color: #ffebee;
            color: #c62828;
            border: 1px solid #ef9a9a;
        }
        
        .status.connected {
            background-color: #e8f5e9;
            color: #2e7d32;
            border: 1px solid #66bb6a;
        }
        
        .status.connecting {
            background-color: #fff3e0;
            color: #e65100;
            border: 1px solid #ffb74d;
        }
        
        .hidden {
            display: none;
        }
        
         .chat-controls {
             background-color: #fdf6e3;
             border-top: 1px solid #d4c499;
             position: fixed;
             bottom: 0;
             left: 0;
             right: 0;
             padding: 0;
             z-index: 1000;
         }

         .chat-toolbar {
             display: -webkit-box;
             display: -webkit-flex;
             display: flex;
             -webkit-box-align: center;
             -webkit-align-items: center;
             align-items: center;
             gap: 0;
             margin: 0;
         }

         .chat-toolbar .model-select {
             -webkit-box-flex: 1;
             -webkit-flex: 1;
             flex: 1;
             min-width: 0;
             margin-bottom: 0;
         }
        
         textarea {
             width: 100%;
             padding: 4px 6px;
             border: 1px solid #ccc;
             border-radius: 0;
             font-family: Arial, sans-serif;
             font-size: 13px;
             resize: vertical;
             min-height: 54px;
             max-height: 120px;
             margin: 0;
             display: block;
         }
        
        .chat-history {
            margin-bottom: 0;
        }
        
        .chat-msg {
            padding: 6px 8px;
            margin: 0;
            border-radius: 0;
            font-family: Arial, sans-serif;
            font-size: 13px;
            line-height: 1.4;
            word-wrap: break-word;
        }
        
        .chat-msg.user {
            white-space: pre-wrap;
            background-color: #e3f2fd;
            border: 1px solid #90caf9;
            color: #1565c0;
        }
        
        .chat-msg.assistant {
            background-color: #fafafa;
            border: 1px solid #e0e0e0;
            color: #333;
            white-space: normal;
        }
        
        .chat-text:empty {
            display: none;
        }
        
        /* Markdown rendered content styles */
        .chat-msg.assistant .chat-text h1,
        .chat-msg.assistant .chat-text h2,
        .chat-msg.assistant .chat-text h3,
        .chat-msg.assistant .chat-text h4,
        .chat-msg.assistant .chat-text h5,
        .chat-msg.assistant .chat-text h6 {
            margin-top: 6px;
            margin-bottom: 3px;
            line-height: 1.3;
        }
        
        .chat-msg.assistant .chat-text h1 { font-size: 1.2em; }
        .chat-msg.assistant .chat-text h2 { font-size: 1.1em; }
        .chat-msg.assistant .chat-text h3 { font-size: 1.05em; }
        
        .chat-msg.assistant .chat-text p {
            margin-bottom: 4px;
        }
        
        .chat-msg.assistant .chat-text pre {
            background-color: #f0f0f0;
            border: 1px solid #ddd;
            border-radius: 0;
            padding: 4px 6px;
            overflow-x: auto;
            font-family: monospace;
            font-size: 12px;
            margin: 4px 0;
            white-space: pre-wrap;
            word-wrap: break-word;
        }
        
        .chat-msg.assistant .chat-text code {
            background-color: #f0f0f0;
            border: 1px solid #ddd;
            border-radius: 2px;
            padding: 1px 4px;
            font-family: monospace;
            font-size: 13px;
        }
        
        .chat-msg.assistant .chat-text pre code {
            background: none;
            border: none;
            padding: 0;
        }
        
        .chat-msg.assistant .chat-text ul,
        .chat-msg.assistant .chat-text ol {
            margin: 6px 0;
            padding-left: 24px;
        }
        
        .chat-msg.assistant .chat-text li {
            margin-bottom: 3px;
        }
        
        .chat-msg.assistant .chat-text blockquote {
            border-left: 3px solid #ccc;
            margin: 8px 0;
            padding: 4px 12px;
            color: #666;
        }
        
        .chat-msg.assistant .chat-text hr {
            border: none;
            border-top: 1px solid #ddd;
            margin: 12px 0;
        }
        
        .chat-msg.assistant .chat-text a {
            color: #1976d2;
            text-decoration: underline;
        }
        
        .chat-msg.assistant .chat-text table {
            border-collapse: collapse;
            margin: 8px 0;
            width: 100%;
        }
        
        .chat-msg.assistant .chat-text th,
        .chat-msg.assistant .chat-text td {
            border: 1px solid #ddd;
            padding: 5px 8px;
            text-align: left;
        }
        
        .chat-msg.assistant .chat-text th {
            background-color: #f0f0f0;
            font-weight: bold;
        }
        
        .chat-msg-label {
            display: none;
        }

        .empty-state {
            color: #999;
            font-size: 18px;
            text-align: center;
            position: fixed;
            top: 25px;
            bottom: 110px;
            left: 0;
            right: 0;
            display: -webkit-box;
            display: -webkit-flex;
            display: flex;
            -webkit-box-align: center;
            -webkit-align-items: center;
            align-items: center;
            -webkit-box-pack: center;
            -webkit-justify-content: center;
            justify-content: center;
        }
        
        button.send {
            background-color: #1976d2;
        }
        
        button.send:hover {
            background-color: #1565c0;
        }
        
        button.stop {
            background-color: #f44336;
        }
        
        button.stop:hover {
            background-color: #da190b;
        }
        
         button.newchat {
             background-color: #ff9800;
         }
         
         button.newchat:hover {
             background-color: #f57c00;
         }

         button.import {
             background-color: #7c4dff;
         }

         button.import:hover {
             background-color: #651fff;
         }
        
        .tool-step {
            padding: 6px 10px;
            margin: 8px 0;
            background-color: #f3f0ff;
            border: 1px solid #d1c4e9;
            border-left: 3px solid #7c4dff;
            font-family: monospace;
            font-size: 12px;
            color: #555;
        }
        
        .tool-step.completed {
            border-left-color: #4CAF50;
            background-color: #f1f8e9;
        }
        
        .tool-step.error {
            border-left-color: #f44336;
            background-color: #ffebee;
        }

        .model-select {
            width: 100%;
            padding: 6px 12px;
            border: none;
            border-radius: 0;
            font-family: Arial, sans-serif;
            font-size: 13px;
            margin: 0;
            -webkit-appearance: none;
            appearance: none;
            background-color: #fff;
            color: #333;
        }

        .session-view {
            display: none;
            background-color: #fff;
            padding-bottom: 50px;
        }

        .session-header {
            padding: 8px 10px;
            font-size: 14px;
            font-weight: bold;
            background-color: #f5f5f5;
            border-bottom: 1px solid #ddd;
        }

        .session-header button {
            margin-right: 10px;
        }

        .session-item {
            padding: 10px;
            border-bottom: 1px solid #eee;
            cursor: pointer;
            font-size: 13px;
        }

        .session-item:active {
            background-color: #e3f2fd;
        }

        .session-title {
            color: #333;
        }

        .session-time {
            color: #999;
            font-size: 11px;
        }

        .session-info {
            padding: 20px;
            text-align: center;
            color: #999;
            font-size: 13px;
        }
    </style>
</head>
<body>
     <div class="container">
        <div id="chatStatus" class="status hidden"></div>
         <div id="chatHistory" class="chat-history">
             <div id="emptyState" class="empty-state">How can I help you today?</div>
         </div>

        <div id="sessionView" class="session-view">
            <div class="session-header">
                <button onclick="hideSessionView()">Back</button>
                Recent Chats
            </div>
            <div id="sessionList"></div>
        </div>
        
        <div id="chatControls" class="chat-controls">
            <div class="chat-toolbar">
                <select id="modelSelect" class="model-select">
                    <?php if (empty($models)): ?>
                    <option value="anthropic/claude-haiku-4-5">anthropic/claude-haiku-4-5</option>
                    <?php else: ?>
                    <?php foreach ($models as $m): ?>
                    <option value="<?php echo htmlspecialchars($m['value']); ?>"<?php if ($m['providerID'] === $defaultProvider && $m['modelID'] === $defaultModel) echo ' selected'; ?>><?php echo htmlspecialchars($m['label']); ?></option>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </select>
                <button id="chatSendBtn" onclick="toggleSendStop()" class="send">Send</button>
                <button id="chatNewBtn" onclick="newChat()" class="newchat" style="display:none">New</button>
                <button id="chatLastBtn" onclick="showLastChats()" class="import">Last</button>
            </div>
            <textarea id="chatPrompt" placeholder="Type your message here... (Ctrl+Enter to send)"></textarea>
        </div>
    </div>

    <script>
        // Old-school JavaScript (ES5) for maximum compatibility
        var chatSource = null;
        // Same-origin by default; proxy.php/reset.php live next to this file.
        var currentAssistantEl = null;
        var currentMsgContainer = null;
        var activeTools = {};
        var streamBuffer = '';
        
        // ---- ES5 Markdown parser ----
        function escapeHtml(str) {
            return str
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }
        
        function parseMarkdown(src) {
            var lines = src.replace(/\r\n/g, '\n').split('\n');
            var html = '';
            var i = 0;
            var len = lines.length;
            
            while (i < len) {
                var line = lines[i];
                
                // Fenced code block (``` with optional lang)
                if (line.match(/^```/)) {
                    var codeLines = [];
                    i++;
                    while (i < len && !lines[i].match(/^```/)) {
                        codeLines.push(escapeHtml(lines[i]));
                        i++;
                    }
                    i++; // skip closing ```
                    html += '<pre><code>' + codeLines.join('\n') + '</code></pre>\n';
                    continue;
                }
                
                // Heading (# to ######)
                var headingMatch = line.match(/^(#{1,6})\s+(.*)$/);
                if (headingMatch) {
                    var level = headingMatch[1].length;
                    html += '<h' + level + '>' + inlineMarkdown(headingMatch[2]) + '</h' + level + '>\n';
                    i++;
                    continue;
                }
                
                // Horizontal rule
                if (line.match(/^(\*{3,}|-{3,}|_{3,})\s*$/)) {
                    html += '<hr>\n';
                    i++;
                    continue;
                }
                
                // Blockquote
                if (line.match(/^>\s?/)) {
                    var quoteLines = [];
                    while (i < len && lines[i].match(/^>\s?/)) {
                        quoteLines.push(lines[i].replace(/^>\s?/, ''));
                        i++;
                    }
                    html += '<blockquote>' + parseMarkdown(quoteLines.join('\n')) + '</blockquote>\n';
                    continue;
                }
                
                // Unordered list (- or * or +)
                if (line.match(/^[\s]*[-*+]\s+/)) {
                    html += parseList(lines, i, 'ul');
                    // Skip past the list lines
                    while (i < len && (lines[i].match(/^[\s]*[-*+]\s+/) || lines[i].match(/^\s+\S/))) {
                        i++;
                    }
                    continue;
                }
                
                // Ordered list (1. 2. etc)
                if (line.match(/^[\s]*\d+\.\s+/)) {
                    html += parseList(lines, i, 'ol');
                    while (i < len && (lines[i].match(/^[\s]*\d+\.\s+/) || lines[i].match(/^\s+\S/))) {
                        i++;
                    }
                    continue;
                }
                
                // Table
                if (i + 1 < len && lines[i + 1] && lines[i + 1].match(/^\|?\s*[-:]+[-| :]*$/)) {
                    var tableResult = parseTable(lines, i);
                    html += tableResult.html;
                    i = tableResult.nextIndex;
                    continue;
                }
                
                // Empty line
                if (line.match(/^\s*$/)) {
                    i++;
                    continue;
                }
                
                // Paragraph - collect consecutive non-empty, non-special lines
                var paraLines = [];
                while (i < len &&
                       !lines[i].match(/^\s*$/) &&
                       !lines[i].match(/^```/) &&
                       !lines[i].match(/^#{1,6}\s/) &&
                       !lines[i].match(/^(\*{3,}|-{3,}|_{3,})\s*$/) &&
                       !lines[i].match(/^>\s?/) &&
                       !lines[i].match(/^[\s]*[-*+]\s+/) &&
                       !lines[i].match(/^[\s]*\d+\.\s+/)) {
                    paraLines.push(lines[i]);
                    i++;
                }
                html += '<p>' + inlineMarkdown(paraLines.join('\n')) + '</p>\n';
            }
            
            return html;
        }
        
        function parseList(lines, startIdx, tag) {
            var items = [];
            var i = startIdx;
            var pattern = tag === 'ul' ? /^[\s]*[-*+]\s+(.*)$/ : /^[\s]*\d+\.\s+(.*)$/;
            
            while (i < lines.length) {
                var match = lines[i].match(pattern);
                if (match) {
                    items.push(match[1]);
                    i++;
                    // Continuation lines (indented)
                    while (i < lines.length && lines[i].match(/^\s+\S/) && !lines[i].match(pattern)) {
                        items[items.length - 1] += ' ' + lines[i].replace(/^\s+/, '');
                        i++;
                    }
                } else {
                    break;
                }
            }
            
            var html = '<' + tag + '>\n';
            for (var j = 0; j < items.length; j++) {
                html += '<li>' + inlineMarkdown(items[j]) + '</li>\n';
            }
            html += '</' + tag + '>\n';
            return html;
        }
        
        function parseTable(lines, startIdx) {
            var i = startIdx;
            var headerLine = lines[i];
            i++; // skip header
            i++; // skip separator (---|---)
            
            var headers = splitTableRow(headerLine);
            var rows = [];
            
            while (i < lines.length && lines[i] && lines[i].match(/\|/)) {
                rows.push(splitTableRow(lines[i]));
                i++;
            }
            
            var html = '<table><thead><tr>';
            for (var h = 0; h < headers.length; h++) {
                html += '<th>' + inlineMarkdown(headers[h]) + '</th>';
            }
            html += '</tr></thead><tbody>';
            
            for (var r = 0; r < rows.length; r++) {
                html += '<tr>';
                for (var c = 0; c < rows[r].length; c++) {
                    html += '<td>' + inlineMarkdown(rows[r][c]) + '</td>';
                }
                html += '</tr>';
            }
            
            html += '</tbody></table>\n';
            return { html: html, nextIndex: i };
        }
        
        function splitTableRow(line) {
            // Remove leading/trailing pipes, then split by |
            var trimmed = line.replace(/^\|/, '').replace(/\|$/, '');
            var cells = trimmed.split('|');
            var result = [];
            for (var i = 0; i < cells.length; i++) {
                result.push(cells[i].replace(/^\s+/, '').replace(/\s+$/, ''));
            }
            return result;
        }
        
        function inlineMarkdown(text) {
            // Escape HTML first
            text = escapeHtml(text);
            
            // Inline code (backticks) - do first to avoid processing inside code
            text = text.replace(/`([^`]+)`/g, '<code>$1</code>');
            
            // Images: ![alt](url)
            text = text.replace(/!\[([^\]]*)\]\(([^)]+)\)/g, '<img src="$2" alt="$1" style="max-width:100%">');
            
            // Links: [text](url)
            text = text.replace(/\[([^\]]+)\]\(([^)]+)\)/g, '<a href="$2">$1</a>');
            
            // Bold + italic: ***text*** or ___text___
            text = text.replace(/\*\*\*(.+?)\*\*\*/g, '<strong><em>$1</em></strong>');
            text = text.replace(/___(.+?)___/g, '<strong><em>$1</em></strong>');
            
            // Bold: **text** or __text__
            text = text.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
            text = text.replace(/__(.+?)__/g, '<strong>$1</strong>');
            
            // Italic: *text* or _text_
            text = text.replace(/\*(.+?)\*/g, '<em>$1</em>');
            text = text.replace(/_(.+?)_/g, '<em>$1</em>');
            
            // Strikethrough: ~~text~~
            text = text.replace(/~~(.+?)~~/g, '<del>$1</del>');
            
            // Line breaks within paragraphs
            text = text.replace(/\n/g, '<br>');
            
            return text;
        }
        
        function renderMarkdownToEl(el, rawText) {
            el.innerHTML = parseMarkdown(rawText);
        }
        
        function showChatStatus(message, type) {
            var statusEl = document.getElementById('chatStatus');
            statusEl.className = 'status ' + type;
            statusEl.textContent = message;
            statusEl.classList.remove('hidden');
        }
        
        function addMessage(role, text) {
            var history = document.getElementById('chatHistory');
            var emptyState = document.getElementById('emptyState');
            if (emptyState) { emptyState.style.display = 'none'; }
            showNewButton();
            
            var msgDiv = document.createElement('div');
            msgDiv.className = 'chat-msg ' + role;
            
            var labelDiv = document.createElement('div');
            labelDiv.className = 'chat-msg-label';
            labelDiv.textContent = role === 'user' ? 'You' : 'Assistant';
            
            var textDiv = document.createElement('div');
            textDiv.className = 'chat-text';
            
            if (role === 'user') {
                textDiv.textContent = text;
            } else {
                // Assistant messages will be rendered as markdown
                streamBuffer = text || '';
                if (streamBuffer) {
                    renderMarkdownToEl(textDiv, streamBuffer);
                }
            }
            
            msgDiv.appendChild(labelDiv);
            msgDiv.appendChild(textDiv);
            history.appendChild(msgDiv);
            
            // Scroll to bottom
            window.scrollTo(0, document.body.scrollHeight);
            
            // Store the container and current text element for streaming
            if (role === 'assistant') {
                currentMsgContainer = msgDiv;
                currentAssistantEl = textDiv;
            }
            
            return textDiv;
        }
        
        function addToolStep(toolName, status, title, partId) {
            if (!currentMsgContainer) return;
            
            // Create or update tool step element
            var toolId = partId ? ('part-' + partId) : ('tool-' + toolName + '-' + title);
            var existing = activeTools[toolId];
            
            if (existing) {
                // Update existing tool step (running -> completed/error)
                if (status === 'completed') {
                    existing.el.className = 'tool-step completed';
                    existing.statusNode.textContent = 'done';
                } else if (status === 'error') {
                    existing.el.className = 'tool-step error';
                    existing.statusNode.textContent = 'error';
                }
                return;
            }
            
            // Build tool step as simple text: "bash running...\nDescription here"
            var stepDiv = document.createElement('div');
            stepDiv.className = 'tool-step' + (status === 'completed' ? ' completed' : '');
            
            // First line: tool name + status
            var headerDiv = document.createElement('div');
            var nameB = document.createElement('b');
            nameB.style.color = status === 'completed' ? '#388e3c' : '#7c4dff';
            nameB.textContent = toolName;
            headerDiv.appendChild(nameB);
            
            var statusNode = document.createTextNode(status === 'completed' ? ' done' : ' running...');
            headerDiv.appendChild(statusNode);
            stepDiv.appendChild(headerDiv);
            
            // Second line: title/description
            if (title) {
                var titleDiv = document.createElement('div');
                titleDiv.style.color = '#666';
                titleDiv.style.fontStyle = 'italic';
                titleDiv.style.marginTop = '2px';
                titleDiv.textContent = title;
                stepDiv.appendChild(titleDiv);
            }
            
            // Append tool step to the end of the container (after current text)
            currentMsgContainer.appendChild(stepDiv);
            activeTools[toolId] = { el: stepDiv, statusNode: statusNode };
            
            // Create a new text div for any text that comes after this tool step
            var newTextDiv = document.createElement('div');
            newTextDiv.className = 'chat-text';
            currentMsgContainer.appendChild(newTextDiv);
            currentAssistantEl = newTextDiv;
            streamBuffer = '';
            
            window.scrollTo(0, document.body.scrollHeight);
        }
        
        var isSending = false;

        function setSendButtonMode(mode) {
            var btn = document.getElementById('chatSendBtn');
            if (mode === 'stop') {
                btn.textContent = 'Stop';
                btn.className = 'stop';
                isSending = true;
            } else {
                btn.textContent = 'Send';
                btn.className = 'send';
                isSending = false;
            }
        }

        function toggleSendStop() {
            if (isSending) {
                stopChat();
            } else {
                sendChat();
            }
        }

        function sendChat() {
            if (typeof EventSource === 'undefined') {
                showChatStatus('Error: SSE not supported in this browser', 'error');
                return;
            }
            
            var prompt = document.getElementById('chatPrompt').value;
            
            if (!prompt) {
                showChatStatus('Please enter a prompt', 'error');
                return;
            }
            
            // Stop existing stream
            if (chatSource !== null) {
                chatSource.close();
            }
            
            // Add user message to history
            addMessage('user', prompt);
            
            // Create empty assistant message that we'll stream into
            activeTools = {};
            currentAssistantEl = addMessage('assistant', '');
            
            // Clear the prompt input
            document.getElementById('chatPrompt').value = '';
            
            // Update send button to stop mode
            setSendButtonMode('stop');
            
            showChatStatus('Thinking...', 'connecting');
            
            // Build URL with query params (EventSource only does GET)
            var modelSelect = document.getElementById('modelSelect');
            var selectedModel = modelSelect.value || 'anthropic/claude-haiku-4-5';
            var modelParts = selectedModel.split('/');
            var providerID = modelParts[0];
            var modelID = modelParts.slice(1).join('/');
            var url = 'proxy.php?prompt=' + encodeURIComponent(prompt)
                + '&provider=' + encodeURIComponent(providerID)
                + '&model=' + encodeURIComponent(modelID);
            
            try {
                chatSource = new EventSource(url);
                
                chatSource.onopen = function() {
                    showChatStatus('Streaming response...', 'connected');
                };
                
                chatSource.onmessage = function(e) {
                    // Check for end of stream
                    if (e.data === '[DONE]') {
                        showChatStatus('Done.', 'success');
                        stopChat();
                        return;
                    }
                    
                    try {
                        var data = JSON.parse(e.data);
                        
                        if (data.error) {
                            showChatStatus('Error: ' + data.error, 'error');
                            if (currentAssistantEl) {
                                currentAssistantEl.textContent += '[Error: ' + data.error + ']';
                            }
                            stopChat();
                            return;
                        }
                        
                        if (data.tool) {
                            addToolStep(data.tool, data.status, data.title, data.id || '');
                        }
                        
                        if (data.text && currentAssistantEl) {
                            streamBuffer += data.text;
                            renderMarkdownToEl(currentAssistantEl, streamBuffer);
                            window.scrollTo(0, document.body.scrollHeight);
                        }
                    } catch (err) {
                        // ignore parse errors
                    }
                };
                
                chatSource.onerror = function() {
                    showChatStatus('Stream ended.', 'info');
                    stopChat();
                };
                
            } catch (e) {
                showChatStatus('Error: ' + e.message, 'error');
                setSendButtonMode('send');
            }
        }
        
        function stopChat() {
            if (chatSource !== null) {
                chatSource.close();
                chatSource = null;
            }
            
            streamBuffer = '';
            currentAssistantEl = null;
            setSendButtonMode('send');
        }
        
        function newChat() {
            // Stop any running stream
            stopChat();
            
            // Clear chat history in the UI and restore empty state
            document.getElementById('chatHistory').innerHTML = '<div id="emptyState" class="empty-state">How can I help you today?</div>';
            document.getElementById('chatPrompt').value = '';
            document.getElementById('chatNewBtn').style.display = 'none';
            
            var statusEl = document.getElementById('chatStatus');
            statusEl.classList.add('hidden');
            
            // Reset session on the server
            var xhr = new XMLHttpRequest();
            xhr.open('GET', 'reset.php', true);
            xhr.send();
        }

        function showNewButton() {
            document.getElementById('chatNewBtn').style.display = '';
        }

        function timeAgo(timestamp) {
            var now = Date.now();
            var diff = Math.floor((now - timestamp) / 1000);
            if (diff < 60) return diff + 's ago';
            diff = Math.floor(diff / 60);
            if (diff < 60) return diff + 'm ago';
            diff = Math.floor(diff / 60);
            if (diff < 24) return diff + 'h ago';
            diff = Math.floor(diff / 24);
            if (diff < 30) return diff + 'd ago';
            return Math.floor(diff / 30) + 'mo ago';
        }

        function showLastChats() {
            // Hide chat, show session list
            document.getElementById('chatHistory').style.display = 'none';
            document.getElementById('chatControls').style.display = 'none';
            var sv = document.getElementById('sessionView');
            sv.style.display = 'block';
            var list = document.getElementById('sessionList');
            list.innerHTML = '<div class="session-info">Loading...</div>';
            window.scrollTo(0, 0);

            var xhr = new XMLHttpRequest();
            xhr.open('GET', 'proxy.php?sessions=1&limit=20', true);
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4) {
                    if (xhr.status !== 200) {
                        list.innerHTML = '<div class="session-info">Failed to load sessions</div>';
                        return;
                    }

                    try {
                        var data = JSON.parse(xhr.responseText);
                    } catch (e) {
                        list.innerHTML = '<div class="session-info">Failed to parse response</div>';
                        return;
                    }

                    if (data.error) {
                        list.innerHTML = '<div class="session-info">' + escapeHtml(data.error) + '</div>';
                        return;
                    }

                    if (!Array.isArray(data) || data.length === 0) {
                        list.innerHTML = '<div class="session-info">No previous chats</div>';
                        return;
                    }

                    var html = '';
                    for (var i = 0; i < data.length; i++) {
                        var s = data[i];
                        var title = s.title || 'Untitled';
                        var time = s.time && s.time.updated ? timeAgo(s.time.updated) : '';
                        html += '<div class="session-item" onclick="loadSession(\'' + s.id + '\')">';
                        html += '<div class="session-title">' + escapeHtml(title) + '</div>';
                        html += '<div class="session-time">' + time + '</div>';
                        html += '</div>';
                    }
                    list.innerHTML = html;
                }
            };
            xhr.send();
        }

        function hideSessionView() {
            document.getElementById('sessionView').style.display = 'none';
            document.getElementById('chatHistory').style.display = '';
            document.getElementById('chatControls').style.display = '';
            window.scrollTo(0, document.body.scrollHeight);
        }

        function loadSession(sessionID) {
            hideSessionView();
            showChatStatus('Loading chat...', 'connecting');

            var xhr = new XMLHttpRequest();
            xhr.open('GET', 'proxy.php?load=' + encodeURIComponent(sessionID), true);
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4) {
                    if (xhr.status !== 200) {
                        showChatStatus('Failed to load chat (HTTP ' + xhr.status + ')', 'error');
                        return;
                    }

                    try {
                        var data = JSON.parse(xhr.responseText);
                    } catch (e) {
                        showChatStatus('Failed to parse response', 'error');
                        return;
                    }

                    if (data.error) {
                        showChatStatus('Error: ' + data.error, 'error');
                        return;
                    }

                    if (!Array.isArray(data) || data.length === 0) {
                        showChatStatus('No messages in this chat', 'info');
                        return;
                    }

                    // Clear current history and render messages
                    document.getElementById('chatHistory').innerHTML = '';
                    var count = 0;

                    for (var i = 0; i < data.length; i++) {
                        var msg = data[i];
                        var info = msg.info || {};
                        var role = info.role || '';
                        var content = '';

                        var parts = msg.parts || [];
                        for (var j = 0; j < parts.length; j++) {
                            if (parts[j].type === 'text' && parts[j].text) {
                                content += parts[j].text;
                            }
                        }

                        if ((role === 'user' || role === 'assistant') && content) {
                            addMessage(role, content);
                            count++;
                        }
                    }

                    // Reset streaming state
                    currentAssistantEl = null;
                    currentMsgContainer = null;
                    streamBuffer = '';

                    showChatStatus('Chat loaded (' + count + ' messages)', 'success');
                    window.scrollTo(0, document.body.scrollHeight);
                }
            };
            xhr.send();
        }

        // Allow Ctrl+Enter to send chat
        document.getElementById('chatPrompt').onkeypress = function(e) {
            if ((e.keyCode === 13 || e.which === 13) && (e.ctrlKey || e.metaKey)) {
                sendChat();
            }
        };
        // Auto-reset session on page load (start fresh)
        (function() {
            var xhr = new XMLHttpRequest();
            xhr.open('GET', 'reset.php', true);
            xhr.send();
        })();

        // Auto-reload when server files change (checks every 3 seconds)
        (function() {
            var reloadUrl = window.location.href;
            var lastContent = null;

            function checkForChanges() {
                var xhr = new XMLHttpRequest();
                xhr.open('GET', reloadUrl, true);
                xhr.onreadystatechange = function() {
                    if (xhr.readyState === 4 && xhr.status === 200) {
                        var content = xhr.responseText;
                        if (lastContent === null) {
                            lastContent = content;
                        } else if (content !== lastContent) {
                            window.location.reload();
                        }
                    }
                };
                xhr.send();
            }

            checkForChanges();
            setInterval(checkForChanges, 3000);
        })();
    </script>
</body>
</html>

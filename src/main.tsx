import React, { useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import './chat.css';

type ChatMessage = {
    role: 'user' | 'assistant';
    content: string;
};

type Config = {
    restUrl: string;
    title: string;
    welcome: string;
    maxLength: number;
    suggestions?: string[];
    aiEnabled?: string; // '1' = AI answers on, '0' = suggested questions only
};

declare global {
    interface Window {
        wpAiAssistant?: Config;
    }
}

const STORAGE_KEY = 'wpAiAssistantConversationId';
const OPEN_KEY = 'wpAiAssistantOpen';

const config: Config | undefined = window.wpAiAssistant;

async function api<T>(path: string, init?: RequestInit): Promise<T> {
    const response = await fetch(config!.restUrl + path, {
        credentials: 'same-origin', // sends the anonymous session cookie
        ...init,
        headers: {
            'Content-Type': 'application/json',
            ...(init?.headers || {}),
        },
    });

    let data: any = null;
    try {
        data = await response.json();
    } catch {
        // Non-JSON response (e.g. PHP fatal error page).
    }

    if (!response.ok) {
        const error = new Error(data?.message || 'Something went wrong. Please try again.');
        (error as any).status = response.status;
        throw error;
    }

    return data as T;
}

/**
 * Render plain text with clickable links (bare URLs and [text](url)).
 * React escapes everything, so this is safe against HTML injection.
 */
function MessageText({ text }: { text: string }) {
    const pattern = /\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)|(https?:\/\/[^\s<>()]+[^\s<>().,!?;:'"])/g;
    const parts: React.ReactNode[] = [];
    let last = 0;
    let match: RegExpExecArray | null;

    while ((match = pattern.exec(text)) !== null) {
        if (match.index > last) {
            parts.push(text.slice(last, match.index));
        }
        const url = match[2] || match[3];
        const label = match[1] || match[3];
        parts.push(
            <a key={match.index} href={url} target="_blank" rel="noopener noreferrer">
                {label}
            </a>
        );
        last = match.index + match[0].length;
    }

    if (last < text.length) {
        parts.push(text.slice(last));
    }

    return <>{parts}</>;
}

function ChatWidget({ cfg }: { cfg: Config }) {
    const aiEnabled = cfg.aiEnabled !== '0';
    const [open, setOpen] = useState(() => sessionStorage.getItem(OPEN_KEY) === '1');
    const [message, setMessage] = useState('');
    const [messages, setMessages] = useState<ChatMessage[]>([]);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [conversationId, setConversationId] = useState(
        () => localStorage.getItem(STORAGE_KEY) || ''
    );
    const listRef = useRef<HTMLDivElement>(null);
    const inputRef = useRef<HTMLTextAreaElement>(null);

    // Restore the previous conversation after a page change / refresh.
    useEffect(() => {
        if (!conversationId) return;

        api<{ messages: ChatMessage[] }>(`conversations/${conversationId}`)
            .then((data) => setMessages(data.messages || []))
            .catch(() => {
                // Session expired or conversation deleted: start fresh.
                localStorage.removeItem(STORAGE_KEY);
                setConversationId('');
            });
        // Only on first load.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        sessionStorage.setItem(OPEN_KEY, open ? '1' : '0');
        if (open) inputRef.current?.focus();
    }, [open]);

    useEffect(() => {
        listRef.current?.scrollTo({ top: listRef.current.scrollHeight });
    }, [messages, loading, open]);

    const sendMessage = async (preset?: string) => {
        const text = (preset ?? message).trim();
        if (!text || loading) return;

        setLoading(true);
        setError('');
        if (preset === undefined) setMessage('');
        setMessages((prev) => [...prev, { role: 'user', content: text }]);

        try {
            const result = await api<{ reply: string; conversation_id: string }>('chat', {
                method: 'POST',
                body: JSON.stringify({
                    conversation_id: conversationId,
                    message: text,
                    page_url: window.location.href,
                }),
            });

            setConversationId(result.conversation_id);
            localStorage.setItem(STORAGE_KEY, result.conversation_id);
            setMessages((prev) => [...prev, { role: 'assistant', content: result.reply }]);
        } catch (err) {
            const status = (err as any)?.status;
            if (status === 404) {
                // Conversation no longer exists: next message starts a new one.
                localStorage.removeItem(STORAGE_KEY);
                setConversationId('');
            }
            setError(err instanceof Error ? err.message : 'Something went wrong.');
        } finally {
            setLoading(false);
            inputRef.current?.focus();
        }
    };

    const newConversation = () => {
        localStorage.removeItem(STORAGE_KEY);
        setConversationId('');
        setMessages([]);
        setMessage('');
        setError('');
        inputRef.current?.focus();
    };

    const suggestions = cfg.suggestions ?? [];

    const suggestionButtons = suggestions.length > 0 && (
        <div className="wpai-suggestions">
            {suggestions.map((question) => (
                <button
                    key={question}
                    type="button"
                    className="wpai-suggestion"
                    onClick={() => sendMessage(question)}
                >
                    {question}
                </button>
            ))}
        </div>
    );

    return (
        <div className="wpai-root">
            {open && (
                <div className="wpai-panel" role="dialog" aria-label={cfg.title}>
                    <div className="wpai-header">
                        <span className="wpai-title">{cfg.title}</span>
                        <div className="wpai-header-actions">
                            {messages.length > 0 && (
                                <button
                                    type="button"
                                    className="wpai-link-btn"
                                    onClick={newConversation}
                                    disabled={loading}
                                >
                                    New chat
                                </button>
                            )}
                            <button
                                type="button"
                                className="wpai-icon-btn"
                                onClick={() => setOpen(false)}
                                aria-label="Close chat"
                            >
                                ×
                            </button>
                        </div>
                    </div>

                    <div className="wpai-messages" ref={listRef}>
                        {cfg.welcome && (
                            <div className="wpai-msg wpai-assistant">{cfg.welcome}</div>
                        )}

                        {/* AI mode: suggestions only in an empty chat, above the messages. */}
                        {aiEnabled && messages.length === 0 && !loading && suggestionButtons}

                        {messages.map((item, index) => (
                            <div key={index} className={`wpai-msg wpai-${item.role}`}>
                                <MessageText text={item.content} />
                            </div>
                        ))}

                        {loading && (
                            <div className="wpai-msg wpai-assistant wpai-typing" aria-label="Assistant is typing">
                                <span></span><span></span><span></span>
                            </div>
                        )}

                        {error && <div className="wpai-error">{error}</div>}

                        {/* Questions-only mode: suggestions always available below the answers. */}
                        {!aiEnabled && !loading && suggestionButtons}
                    </div>

                    {aiEnabled && (
                    <form
                        className="wpai-input"
                        onSubmit={(e) => {
                            e.preventDefault();
                            sendMessage();
                        }}
                    >
                        <textarea
                            ref={inputRef}
                            value={message}
                            maxLength={cfg.maxLength}
                            onChange={(e) => setMessage(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter' && !e.shiftKey) {
                                    e.preventDefault();
                                    sendMessage();
                                }
                            }}
                            placeholder="Type your question…"
                            rows={2}
                            disabled={loading}
                        />
                        <button type="submit" disabled={loading || !message.trim()}>
                            Send
                        </button>
                    </form>
                    )}
                </div>
            )}

            <button
                type="button"
                className="wpai-launcher"
                onClick={() => setOpen((o) => !o)}
                aria-label={open ? 'Close chat' : 'Open chat'}
                aria-expanded={open}
            >
                {open ? '×' : (
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M4 4h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H8l-4 4V6a2 2 0 0 1 2-2z" />
                    </svg>
                )}
            </button>
        </div>
    );
}

if (config) {
    let rootElement = document.getElementById('wp-ai-assistant-chat');

    if (!rootElement) {
        rootElement = document.createElement('div');
        rootElement.id = 'wp-ai-assistant-chat';
        document.body.appendChild(rootElement);
    }

    createRoot(rootElement).render(
        <React.StrictMode>
            <ChatWidget cfg={config} />
        </React.StrictMode>
    );
}

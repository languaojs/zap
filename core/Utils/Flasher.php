<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Utils;

class Flasher
{
    /**
     * Append a flash message to the queue
     */
    public function set(string $type, string $title, string $message): void 
    {
        $this->startSession();
        $_SESSION['flash'][] = [
            'type'    => $type,
            'title'   => $title,
            'message' => $message
        ];
    }

    /**
     * Display all flash messages and clear the session queue
     */
    public function flash(): void 
    {
        $this->startSession();
        if (empty($_SESSION['flash'])) {
            return;
        }

        $icons = [
            'success' => '&#10004;',
            'info'    => '&#8505;',
            'warning' => '&#9888;',
            'error'   => '&#10006;'
        ];

        echo "<div class='flash-container'>";

        foreach ($_SESSION['flash'] as $flash) {
            $type = $flash['type'];
            $icon = $icons[$type] ?? $icons['info'];
            $classType = htmlspecialchars((string) $type, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

            echo "
            <div class='flash-message flash-{$classType}'>
                <div class='flash-icon'>{$icon}</div>
                <div class='flash-body'>
                    <div class='flash-title'>" . htmlspecialchars($flash['title'], ENT_QUOTES, 'UTF-8') . "</div>
                    <div class='flash-text'>" . htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') . "</div>
                </div>
                <button class='flash-close' onclick=\"this.parentElement.remove()\">&times;</button>
            </div>
            ";
        }

        echo "</div>";

        unset($_SESSION['flash']);
    }

    private function startSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            if (headers_sent($file, $line)) {
                throw new \RuntimeException("Unable to start session after output at {$file}:{$line}.");
            }
            if (!session_start()) {
                throw new \RuntimeException('Unable to start the PHP session.');
            }
        }
    }
}
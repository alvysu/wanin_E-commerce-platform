<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return ['Laravel' => app()->version()];
});

// 開發環境查看日誌（僅限本地/開發環境使用）
Route::get('/dev/logs', function () {
    $logFile = storage_path('logs/laravel.log');
    
    if (!file_exists($logFile)) {
        return response()->json([
            'error' => 'Log file not found',
            'path' => $logFile,
        ], 404);
    }
    
    // 讀取最後 200 行
    $lines = [];
    $file = new SplFileObject($logFile);
    $file->seek(PHP_INT_MAX);
    $totalLines = $file->key();
    
    $startLine = max(0, $totalLines - 200);
    $file->seek($startLine);
    
    while (!$file->eof()) {
        $lines[] = $file->current();
        $file->next();
    }
    
    $content = implode('', $lines);
    
    return response('<html>
    <head>
        <title>Laravel Logs</title>
        <style>
            body {
                margin: 0;
                padding: 20px;
                background: #1e1e1e;
                color: #d4d4d4;
                font-family: "Consolas", "Monaco", monospace;
                font-size: 13px;
                line-height: 1.6;
            }
            .header {
                background: #2d2d30;
                padding: 15px 20px;
                margin: -20px -20px 20px -20px;
                border-bottom: 2px solid #007acc;
            }
            .header h1 {
                margin: 0;
                font-size: 18px;
                color: #ffffff;
            }
            .header .info {
                margin-top: 5px;
                font-size: 12px;
                color: #888;
            }
            .log-content {
                white-space: pre-wrap;
                word-wrap: break-word;
                background: #252526;
                padding: 20px;
                border-radius: 4px;
                border: 1px solid #3e3e42;
            }
            .ERROR, .error {
                color: #f48771;
                font-weight: bold;
            }
            .WARNING, .warning {
                color: #dcdcaa;
                font-weight: bold;
            }
            .INFO, .info {
                color: #4ec9b0;
            }
            .refresh-btn {
                display: inline-block;
                background: #007acc;
                color: white;
                padding: 8px 16px;
                text-decoration: none;
                border-radius: 4px;
                margin-left: 15px;
                font-size: 12px;
            }
            .refresh-btn:hover {
                background: #005a9e;
            }
            .filters {
                margin-bottom: 15px;
            }
            .filter-btn {
                background: #3e3e42;
                color: #d4d4d4;
                border: 1px solid #555;
                padding: 6px 12px;
                margin-right: 5px;
                cursor: pointer;
                border-radius: 3px;
                font-size: 12px;
            }
            .filter-btn.active {
                background: #007acc;
                border-color: #007acc;
                color: white;
            }
        </style>
    </head>
    <body>
        <div class="header">
            <h1>📋 Laravel Application Logs</h1>
            <div class="info">
                File: ' . $logFile . ' | 
                Total Lines: ' . $totalLines . ' | 
                Showing: Last 200 lines
                <a href="/dev/logs" class="refresh-btn">🔄 Refresh</a>
            </div>
        </div>
        <div class="filters">
            <button class="filter-btn active" onclick="filterLogs(\'all\')">All</button>
            <button class="filter-btn" onclick="filterLogs(\'error\')">Errors</button>
            <button class="filter-btn" onclick="filterLogs(\'warning\')">Warnings</button>
            <button class="filter-btn" onclick="filterLogs(\'info\')">Info</button>
            <button class="filter-btn" onclick="filterLogs(\'payment\')">Payment</button>
        </div>
        <div class="log-content" id="logContent">' . htmlspecialchars($content) . '</div>
        <script>
            function filterLogs(type) {
                const content = document.getElementById("logContent");
                const text = content.textContent;
                const lines = text.split("\\n");
                
                document.querySelectorAll(".filter-btn").forEach(btn => {
                    btn.classList.remove("active");
                });
                event.target.classList.add("active");
                
                if (type === "all") {
                    content.textContent = text;
                    return;
                }
                
                const filtered = lines.filter(line => {
                    const lower = line.toLowerCase();
                    switch(type) {
                        case "error":
                            return lower.includes("error") || lower.includes(".error");
                        case "warning":
                            return lower.includes("warning");
                        case "info":
                            return lower.includes("info");
                        case "payment":
                            return lower.includes("payment") || lower.includes("gateway");
                        default:
                            return true;
                    }
                });
                
                content.textContent = filtered.join("\\n");
            }
            
            // Auto-refresh every 5 seconds (optional)
            // setInterval(() => window.location.reload(), 5000);
        </script>
    </body>
    </html>');
})->middleware('web');

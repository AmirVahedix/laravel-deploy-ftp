<?php

namespace AmirVahedix\DeployFtp\Commands;

use Illuminate\Console\Command;

class DeployFtpEditCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'deploy:ftp-edit
        {file? : The relative path of the remote file to edit}
        {--host= : FTP Host}
        {--user= : FTP Username}
        {--password= : FTP Password}
        {--port= : FTP Port (defaults to 21)}
        {--ssl : Use SSL/TLS connection (FTPS)}
        {--root= : FTP root directory path (e.g. /public_html)}
        {--editor=vim : The text editor binary to use (defaults to vim)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Downloads a remote file from FTP server, opens it in vim (or specified editor), and re-uploads it on save';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->components->info('Starting FTP Remote File Editor...');

        // 1. Gather FTP configuration (CLI options -> config file -> env defaults)
        $host = $this->option('host') ?: config('deploy-ftp.host', env('FTP_DEPLOY_HOST'));
        $user = $this->option('user') ?: config('deploy-ftp.username', env('FTP_DEPLOY_USERNAME'));
        $password = $this->option('password') ?: config('deploy-ftp.password', env('FTP_DEPLOY_PASSWORD'));
        $port = (int) ($this->option('port') ?: config('deploy-ftp.port', env('FTP_DEPLOY_PORT', 21)));
        $ssl = $this->option('ssl') || config('deploy-ftp.ssl', env('FTP_DEPLOY_SSL', false));
        $root = $this->option('root') ?: config('deploy-ftp.root', env('FTP_DEPLOY_ROOT', '/'));

        if (empty($host) || empty($user) || empty($password)) {
            $this->error('FTP Host, Username, and Password are required in config/deploy-ftp.php or .env file.');

            return 1;
        }

        // 2. Get remote file path
        $remoteFile = $this->argument('file');
        if (empty($remoteFile)) {
            $remoteFile = $this->ask('Enter remote file path to edit');
        }

        if (empty($remoteFile)) {
            $this->error('Remote file path cannot be empty.');

            return 1;
        }

        $remoteFile = str_replace('\\', '/', trim($remoteFile));

        // 3. FTP Connection and Download
        $conn = null;
        $tempPath = null;

        try {
            $this->line("Connecting to FTP host: {$host} on port {$port}...");
            $conn = $ssl ? @ftp_ssl_connect($host, $port, 90) : @ftp_connect($host, $port, 90);

            if (! $conn) {
                $this->error("Could not connect to FTP host: {$host} on port {$port}");

                return 1;
            }

            $this->line("Logging in as user: {$user}...");
            if (! @ftp_login($conn, $user, $password)) {
                $this->error("FTP login failed for user: {$user}");

                return 1;
            }

            $this->line('Setting passive mode...');
            if (! @ftp_pasv($conn, true)) {
                $this->warn('Could not set passive mode, continuing anyway.');
            }

            // Normalise and change to root directory if specified
            $root = rtrim($root, '/');
            if ($root !== '' && $root !== '/' && $root !== '.') {
                $this->line("Changing remote directory to root: {$root}...");
                if (! @ftp_chdir($conn, $root)) {
                    $this->error("Failed to change to remote root directory: {$root}");

                    return 1;
                }
            }

            // Create temporary file with preserved extension for syntax highlighting
            $extension = pathinfo($remoteFile, PATHINFO_EXTENSION);
            $suffix = $extension !== '' ? '.'.$extension : '';
            $tempPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ftp_edit_'.md5($remoteFile).$suffix;

            $this->line("Downloading remote file '{$remoteFile}'...");

            $downloaded = @ftp_get($conn, $tempPath, $remoteFile, FTP_BINARY);

            if (! $downloaded) {
                $this->warn("Remote file '{$remoteFile}' does not exist or could not be downloaded.");
                if (! $this->confirm('Create a new file and upload it upon saving?', true)) {
                    $this->info('Editing cancelled.');

                    return 0;
                }
                file_put_contents($tempPath, '');
            } else {
                $this->info("Downloaded '{$remoteFile}' successfully.");
            }

            $initialHash = file_exists($tempPath) ? md5_file($tempPath) : '';

            // 4. Open Editor
            $editor = $this->option('editor') ?: 'vim';
            $this->line("Opening editor ({$editor}) for file...");

            $editorExitCode = $this->openEditor($editor, $tempPath);

            if ($editorExitCode !== 0) {
                $this->warn("Editor exited with status code: {$editorExitCode}");
            }

            // 5. Check modifications and re-upload
            if (! file_exists($tempPath)) {
                $this->error('Temporary file was deleted during editing session.');

                return 1;
            }

            $currentHash = md5_file($tempPath);

            if ($initialHash === $currentHash && $downloaded) {
                $this->info('No changes detected in file. Skipping FTP re-upload.');

                return 0;
            }

            $this->line("Uploading updated file back to remote path '{$remoteFile}'...");

            $remoteDir = dirname($remoteFile);
            if (! $this->ensureRemoteDirExists($conn, $remoteDir)) {
                $this->error("Failed to create or verify remote directory for: {$remoteFile}");

                return 1;
            }

            if (@ftp_put($conn, $remoteFile, $tempPath, FTP_BINARY)) {
                $this->components->info("File '{$remoteFile}' successfully re-uploaded to remote FTP host!");

                return 0;
            } else {
                $this->error("Failed to upload updated file '{$remoteFile}' to FTP server.");

                return 1;
            }

        } catch (\Throwable $e) {
            $this->error("An error occurred while editing remote file: {$e->getMessage()}");

            return 1;
        } finally {
            if (! empty($tempPath) && file_exists($tempPath)) {
                @unlink($tempPath);
            }
            if ($conn) {
                @ftp_close($conn);
            }
        }
    }

    /**
     * Open file with specified CLI editor attached to standard TTY streams.
     * Falls back to nano if preferred editor cannot be opened or is missing.
     */
    protected function openEditor(string $preferredEditor, string $filePath): int
    {
        $editor = $this->resolveEditor($preferredEditor);

        $exitCode = $this->runProcessEditor($editor, $filePath);

        if ($exitCode === 127 && $editor !== 'nano' && $this->isExecutableAvailable('nano')) {
            $this->warn("Editor '{$editor}' failed to open. Falling back to 'nano'...");
            $editor = 'nano';
            $exitCode = $this->runProcessEditor($editor, $filePath);
        }

        return $exitCode;
    }

    /**
     * Resolve the editor to use, checking if preferred editor is available or falling back to nano.
     */
    protected function resolveEditor(string $preferredEditor): string
    {
        if ($this->isExecutableAvailable($preferredEditor)) {
            return $preferredEditor;
        }

        if ($preferredEditor !== 'nano' && $this->isExecutableAvailable('nano')) {
            $this->warn("Editor '{$preferredEditor}' could not be found. Falling back to 'nano'...");

            return 'nano';
        }

        return $preferredEditor;
    }

    /**
     * Check if a CLI executable is available on the system PATH.
     */
    protected function isExecutableAvailable(string $binary): bool
    {
        $command = windows_os()
            ? 'where '.escapeshellarg($binary).' 2>NUL'
            : 'command -v '.escapeshellarg($binary).' 2>/dev/null';

        $output = @shell_exec($command);

        return ! empty(trim((string) $output));
    }

    /**
     * Launch the editor binary process.
     */
    protected function runProcessEditor(string $editor, string $filePath): int
    {
        $descriptors = [
            0 => STDIN,
            1 => STDOUT,
            2 => STDERR,
        ];

        $command = escapeshellcmd($editor).' '.escapeshellarg($filePath);
        $process = @proc_open($command, $descriptors, $pipes);

        if (is_resource($process)) {
            return proc_close($process);
        }

        $resultCode = 0;
        passthru($command, $resultCode);

        return $resultCode;
    }

    /**
     * Ensure the remote directory path exists, creating subfolders recursively.
     *
     * @param  resource  $conn
     */
    protected function ensureRemoteDirExists($conn, string $dir): bool
    {
        if ($dir === '.' || $dir === '/' || $dir === '') {
            return true;
        }

        $dir = str_replace('\\', '/', $dir);
        $parts = explode('/', $dir);
        $originalDir = @ftp_pwd($conn);

        if ($originalDir === false) {
            $originalDir = '/';
        }

        $success = true;

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            if (! @ftp_chdir($conn, $part)) {
                if (! @ftp_mkdir($conn, $part)) {
                    $success = false;
                    break;
                }
                if (! @ftp_chdir($conn, $part)) {
                    $success = false;
                    break;
                }
            }
        }

        @ftp_chdir($conn, $originalDir);

        return $success;
    }
}

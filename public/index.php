<?php
declare(strict_types=1);

const PUBLIC_URL = 'https://felix-g.unaux.com/';
const MAX_IMAGE_BYTES = 1500000;

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function textField(string $name): string
{
    return is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
}

function redirectToAdmin(): never
{
    header('Location: ?admin', true, 303);
    exit;
}

function coverImage(): array
{
    $file = $_FILES['cover'] ?? null;
    if ($file === null || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }

    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > MAX_IMAGE_BYTES) {
        throw new InvalidArgumentException('Upload an image under 1.5 MB.');
    }

    $path = $file['tmp_name'];
    $info = getimagesize($path);
    $allowed = ['image/jpeg', 'image/png', 'image/webp'];
    if (!$info || !in_array($info['mime'], $allowed, true) || $info[0] * $info[1] > 16000000) {
        throw new InvalidArgumentException('Choose a JPEG, PNG or WebP image up to 16 megapixels.');
    }

    $data = file_get_contents($path);
    if ($data === false) {
        throw new InvalidArgumentException('The image could not be read. Please try again.');
    }

    return [$info['mime'], $data];
}

$admin = isset($_GET['admin']);
$method = $_SERVER['REQUEST_METHOD'];
$error = '';
$notice = '';
$projects = [];
$authenticated = false;
$configured = false;

try {
    $configPath = dirname(__DIR__) . '/config.php';
    if (!is_file($configPath)) {
        $configPath = __DIR__ . '/config.php';
    }
    if (!is_file($configPath)) {
        throw new RuntimeException('Missing portfolio configuration.');
    }
    $config = require $configPath;
    $db = new PDO($config['dsn'], $config['db_user'], $config['db_password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $configured = true;

    if (isset($_GET['image'])) {
        $id = filter_input(INPUT_GET, 'image', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $query = $db->prepare('SELECT image_mime, image_data FROM projects WHERE id = ?');
        $query->execute([$id ?: 0]);
        $image = $query->fetch();
        if (!$image || !$image['image_data']) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: ' . $image['image_mime']);
        header('Cache-Control: public, max-age=86400');
        echo $image['image_data'];
        exit;
    }

    if ($admin) {
        header('Cache-Control: no-store');
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $local = PHP_SAPI === 'cli-server' && in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1'], true);
        if (!$https && !$local) {
            header('Location: ' . PUBLIC_URL . '?admin', true, 303);
            exit;
        }
        session_start([
            'use_strict_mode' => 1,
            'cookie_httponly' => 1,
            'cookie_secure' => $https,
            'cookie_samesite' => 'Strict',
        ]);
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
        $authenticated = $_SESSION['admin'] ?? false;
        $notice = $_SESSION['notice'] ?? '';
        unset($_SESSION['notice']);
    }

    if ($method === 'POST') {
        if (!$admin || !hash_equals($_SESSION['csrf'], textField('csrf'))) {
            http_response_code(403);
            exit('The form expired. Reload the page and try again.');
        }

        $action = textField('action');
        if ($action === 'login') {
            $password = $_POST['password'] ?? null;
            if (is_string($password) && strlen($password) <= 72 && password_verify($password, $config['admin_hash'])) {
                session_regenerate_id(true);
                $_SESSION = ['admin' => true, 'csrf' => bin2hex(random_bytes(32))];
                redirectToAdmin();
            }
            usleep(400000);
            $error = 'Incorrect password.';
        } elseif (!$authenticated) {
            http_response_code(403);
            exit('Sign in to manage projects.');
        } elseif ($action === 'logout') {
            $_SESSION = [];
            session_regenerate_id(true);
            redirectToAdmin();
        } elseif ($action === 'publish') {
            try {
                $title = textField('title');
                $description = textField('description');
                $url = textField('project_url');
                if ($title === '' || mb_strlen($title) > 100 || $description === '' || mb_strlen($description) > 1500) {
                    throw new InvalidArgumentException('Enter a title and description within the form limits.');
                }
                if ($url !== '' && (strlen($url) > 500 || !filter_var($url, FILTER_VALIDATE_URL) ||
                    !in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['https', 'http'], true))) {
                    throw new InvalidArgumentException('Enter a valid HTTP or HTTPS project link.');
                }
                [$mime, $data] = coverImage();
                $query = $db->prepare(
                    'INSERT INTO projects (title, description, project_url, image_mime, image_data) VALUES (?, ?, ?, ?, ?)'
                );
                $query->bindValue(1, $title);
                $query->bindValue(2, $description);
                $query->bindValue(3, $url);
                $query->bindValue(4, $mime, $mime === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
                $query->bindValue(5, $data, $data === null ? PDO::PARAM_NULL : PDO::PARAM_LOB);
                $query->execute();
                $_SESSION['notice'] = 'Project published.';
                redirectToAdmin();
            } catch (InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        } elseif ($action === 'delete') {
            $id = filter_var(textField('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$id) {
                http_response_code(400);
                exit('Invalid project.');
            }
            $query = $db->prepare('DELETE FROM projects WHERE id = ?');
            $query->execute([$id]);
            $_SESSION['notice'] = 'Project deleted.';
            redirectToAdmin();
        }
    }

    if (!$admin || $authenticated) {
        $projects = $db->query(
            'SELECT id, title, description, project_url, image_mime FROM projects ORDER BY id DESC'
        )->fetchAll();
    }
} catch (Throwable $exception) {
    error_log('Portfolio backend error: ' . get_class($exception) . ' (' . $exception->getCode() . ')');
    http_response_code(503);
    $configured = false;
    $error = 'The portfolio is temporarily unavailable.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Felix G’s personal portfolio and selected projects.">
    <?php if ($admin): ?>
    <meta name="robots" content="noindex">
    <?php else: ?>
    <link rel="canonical" href="<?= PUBLIC_URL ?>">
    <?php endif; ?>
    <title><?= $admin ? 'Manage projects' : 'Felix G · Portfolio' ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <header class="site-header wrap">
        <a class="brand" href="./">Felix<span>.</span></a>
        <nav aria-label="Main navigation">
            <a href="<?= $admin ? './' : '#work' ?>"><?= $admin ? 'View portfolio' : 'Work' ?></a>
        </nav>
    </header>
    <main class="wrap">
    <?php if ($admin): ?>
        <section class="management">
            <h1>Manage projects</h1>
            <?php if ($error): ?><p role="alert"><?= escape($error) ?></p><?php endif; ?>
            <?php if ($notice): ?><p role="status"><?= escape($notice) ?></p><?php endif; ?>
            <?php if ($configured && !$authenticated): ?>
            <form method="post" action="?admin">
                <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="login">
                <label>Password <input name="password" type="password" autocomplete="current-password" required></label>
                <button>Sign in</button>
            </form>
            <?php elseif ($configured): ?>
            <form method="post" action="?admin" enctype="multipart/form-data">
                <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="publish">
                <label>Project title <input name="title" maxlength="100" value="<?= escape(textField('title')) ?>" required></label>
                <label>Description <textarea name="description" maxlength="1500" rows="5" required><?= escape(textField('description')) ?></textarea></label>
                <label>Project link <input name="project_url" type="url" maxlength="500" value="<?= escape(textField('project_url')) ?>"></label>
                <label>Cover image <small>JPEG, PNG or WebP, up to 1.5 MB</small><input name="cover" type="file" accept="image/jpeg,image/png,image/webp"></label>
                <button>Publish project</button>
            </form>
            <?php if ($projects): ?>
            <h2>Published projects</h2>
            <ul class="manage-list">
                <?php foreach ($projects as $project): ?>
                <li>
                    <?= escape($project['title']) ?>
                    <details>
                        <summary>Delete</summary>
                        <form method="post" action="?admin">
                            <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $project['id'] ?>">
                            <button>Confirm deletion</button>
                        </form>
                    </details>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
            <form method="post" action="?admin">
                <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="logout">
                <button class="secondary">Sign out</button>
            </form>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <section class="hero" aria-labelledby="intro">
            <h1 id="intro">Felix G<span>.</span></h1>
            <p>Personal portfolio</p>
        </section>
        <section id="work" class="work" aria-labelledby="work-title">
            <h2 id="work-title">Selected work</h2>
            <?php if (!$configured): ?>
            <p><?= escape($error) ?></p>
            <?php elseif (!$projects): ?>
            <p>Projects will appear here as they’re published.</p>
            <?php else: ?>
            <div class="projects">
                <?php foreach ($projects as $project): ?>
                <article>
                    <?php if ($project['image_mime']): ?>
                    <img src="?image=<?= (int) $project['id'] ?>" alt="" loading="lazy">
                    <?php endif; ?>
                    <div class="project-text">
                        <h3><?= escape($project['title']) ?></h3>
                        <p><?= escape($project['description']) ?></p>
                        <?php if ($project['project_url']): ?>
                        <a href="<?= escape($project['project_url']) ?>">View project <span aria-hidden="true">↗</span></a>
                        <?php endif; ?>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    </main>
    <footer class="site-footer wrap"><span>Felix G</span><a href="?admin">Manage projects</a></footer>
</body>
</html>

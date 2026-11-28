<?php
// Shared administrative entry point. Contexts are derived from live DB permissions.
function odPortalOptions(array $user, array $organizations): array {
    $options = [];
    if ($user['role'] === 'admin' && in_array($user['admin_role'] ?? null, ['super_admin','event_admin','announcement_admin'], true)) {
        $options['admin'] = 'Administrator Portal';
    }
    if (in_array($user['role'], ['student','admin'], true)) {
        foreach ($organizations as $org) {
            $id = (int)$org['id'];
            if ($id > 0 && in_array($org['officer_role'], ['president','officer'], true)) {
                $options['org:'.$id] = $org['name'].' · '.ucfirst($org['officer_role']);
            }
        }
    }
    return $options;
}
function odLoadPortalUser(PDO $pdo, int $id): ?array {
    $s = $pdo->prepare('SELECT u.id,u.first_name,u.role,ar.role AS admin_role FROM users u LEFT JOIN admin_roles ar ON ar.user_id=u.id WHERE u.id=? LIMIT 1');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}
function odLoadPortalOptions(PDO $pdo, array $user): array {
    $s = $pdo->prepare('SELECT g.id,g.name,o.officer_role FROM organization_officers o JOIN organizations g ON g.id=o.organization_id WHERE o.user_id=? AND g.archived_at IS NULL ORDER BY g.name,g.id');
    $s->execute([$user['id']]);
    return odPortalOptions($user, $s->fetchAll());
}
// Do not set user_id for organization contexts. Existing central/student guards remain isolated.
function odPortalSession(array $user, string $context, array $options): array {
    if ($context === 'student' && $user['role'] === 'student') {
        return [['user_id'=>(int)$user['id'],'user_name'=>$user['first_name'],'user_role'=>'student'], '/OneDolphins/dashboard.php'];
    }
    if (!isset($options[$context])) throw new DomainException('Portal access is unavailable.');
    if ($context === 'admin') {
        return [['user_id'=>(int)$user['id'],'user_name'=>$user['first_name'],'user_role'=>'admin'], '/OneDolphins/admin/index.php'];
    }
    if (preg_match('/\Aorg:([1-9][0-9]*)\z/', $context, $m)) {
        return [['org_user_id'=>(int)$user['id'],'org_id'=>(int)$m[1]], '/OneDolphins/organization/index.php'];
    }
    throw new DomainException('Invalid portal.');
}
function odEnterPortal(array $user, string $context, array $options): void {
    [$session,$url] = odPortalSession($user,$context,$options);
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION = $session;
    header('Location: '.$url, true, 303);
    exit;
}

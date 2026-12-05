<?php
/**
 * Canonical announcement categories for the student portal.
 * Expressions below are supplied only by the application, never from requests.
 */
function odAnnouncementCategoryCase(string $identitySql, string $fallbackSql): string
{
    return "CASE
        WHEN LOWER($identitySql) REGEXP '(^|[^a-z0-9])aws([^a-z0-9]|$)' THEN 'AWS'
        WHEN LOWER($identitySql) REGEXP '(^|[^a-z0-9])(computer[[:space:]]+society|comsoc)([^a-z0-9]|$)' THEN 'Computer Society'
        WHEN LOWER($identitySql) REGEXP '(^|[^a-z0-9])(usg|university[[:space:]]+student[[:space:]]+government)([^a-z0-9]|$)' THEN 'USG'
        ELSE $fallbackSql
    END";
}

/** Select using aliases a (announcements) and g (organizations). */
function odAnnouncementEffectiveCategorySql(): string
{
    $mapped = odAnnouncementCategoryCase(
        "CONCAT_WS(' ', COALESCE(g.name, a.author), g.acronym)",
        "a.category"
    );
    return "CASE WHEN a.organization_id IS NOT NULL OR a.category = 'Organization'
        THEN ($mapped) ELSE a.category END";
}

/** Resolve the publishing organization's category from its authorized DB identity. */
function odAnnouncementCategoryForOrganization(PDO $pdo, int $organizationId): string
{
    $categorySql = odAnnouncementCategoryCase(
        "CONCAT_WS(' ', g.name, g.acronym)",
        "'Organization'"
    );
    $stmt = $pdo->prepare("SELECT $categorySql FROM organizations g WHERE g.id = ?");
    $stmt->execute([$organizationId]);
    $category = $stmt->fetchColumn();
    if ($category === false) {
        throw new DomainException('Organization not found.');
    }
    return (string)$category;
}

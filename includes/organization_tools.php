<?php
function orgEscape($v): string { return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function orgQuery(PDO $pdo, string $sql, array $args=[]): PDOStatement { $s=$pdo->prepare($sql); $s->execute($args); return $s; }
function orgPost(string $k): string { return is_string($_POST[$k]??null)?trim($_POST[$k]):''; }
function orgId($v): int { $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); return $n?:0; }
function orgCsrf(): string { return $_SESSION['org_csrf']??=bin2hex(random_bytes(32)); }
function orgCheckCsrf(): void { if (!hash_equals(orgCsrf(),orgPost('csrf_token'))) {http_response_code(403);exit('Invalid request token.');} }
function orgAudit(PDO $pdo,int $org,int $actor,string $action,string $entity,int $id,array $details=[]): void {
 orgQuery($pdo,'INSERT INTO audit_logs (organization_id,admin_id,action,entity_type,entity_id,details) VALUES (?,?,?,?,?,?)',[$org,$actor,$action,$entity,$id,json_encode($details,JSON_THROW_ON_ERROR)]);
}
function orgNormalizeProgram(string $value): string {
 $value=(function_exists("mb_strtolower") ? mb_strtolower(trim($value)) : strtolower(trim($value))); $value=preg_replace('/[^\p{L}\p{N}]+/u',' ',$value); $value=trim($value);
 $aliases=['bsit'=>'information technology','bs it'=>'information technology','b sit'=>'information technology','bachelor of science in information technology'=>'information technology','bs information technology'=>'information technology','bscs'=>'computer science','bs cs'=>'computer science','bs computer science'=>'computer science','bachelor of science in computer science'=>'computer science','bsis'=>'information systems','bs is'=>'information systems','bs information systems'=>'information systems','bachelor of science in information systems'=>'information systems'];
 return $aliases[$value]??preg_replace('/^(bachelor of science in |bachelor of arts in |bs |ba )/','',$value);
}
function orgRecommendation(string $program,array $org,array $mapped): string {
 $p=orgNormalizeProgram($program); if ($p==='') return '';
 foreach($mapped as $m) if (orgNormalizeProgram($m)===$p) return 'Matches your program';
 $raw=($org['name']??'').' '.($org['acronym']??'').' '.($org['description']??''); $name=function_exists('mb_strtolower')?mb_strtolower($raw):strtolower($raw);
 // Conservative text match; explicit program mappings take precedence.
 if (in_array($p,['information technology','computer science','information systems'],true) && preg_match('/\b(information technology|computer science|computer society|information systems|computing|programming|coding|software development|cybersecurity|bsit|bscs|bsis)\b/i',$name)) return 'Computing-related interests';
 if (strlen($p)>=5 && str_contains($name,$p)) return 'Related to your program';
 return '';
}

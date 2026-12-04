<?php
// Read-only analytics. No INSERT, UPDATE, DELETE or schema mutation.
function adbsRows(PDO $pdo, string $sql, array $args = []): array {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($args);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
function adbsDate(string $value): ?DateTimeImmutable {
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$value)) return null;
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Manila'));
    return $d && $d->format('Y-m-d') === $value ? $d : null;
}
function adbsPeriod(array $query): array {
    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
    $defaultStart = $today->modify('first day of this month')->format('Y-m-d');
    $defaultEnd = $today->format('Y-m-d');
    $from = $query['from'] ?? $defaultStart;
    $to = $query['to'] ?? $defaultEnd;
    $a = is_string($from) ? adbsDate($from) : null;
    $b = is_string($to) ? adbsDate($to) : null;
    if (!$a || !$b || $a > $b || $a->diff($b)->days > 365 || $b->format('Y-m-d') > '9999-12-30' || $a->format('Y-m-d') < '1000-01-01') {
        return ['from'=>$defaultStart, 'to'=>$defaultEnd, 'args'=>null, 'error'=>'Enter a valid date range of at most 366 calendar days.'];
    }
    return ['from'=>$from, 'to'=>$to, 'args'=>['from'=>$from.' 00:00:00','until'=>$b->modify('+1 day')->format('Y-m-d').' 00:00:00'], 'error'=>null];
}
function adbsSchema(PDO $pdo): array {
    $tables = adbsRows($pdo, "SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME");
    $columns = adbsRows($pdo, "SELECT TABLE_NAME AS table_name,COLUMN_NAME AS column_name,COLUMN_TYPE AS column_type,IS_NULLABLE AS nullable,COLUMN_KEY AS column_key FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION");
    $keys = adbsRows($pdo, "SELECT TABLE_NAME AS child_table,COLUMN_NAME AS child_column,REFERENCED_TABLE_NAME AS parent_table,REFERENCED_COLUMN_NAME AS parent_column,CONSTRAINT_NAME AS constraint_name FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION");
    $indexes = adbsRows($pdo, "SELECT TABLE_NAME AS table_name,INDEX_NAME AS index_name,NON_UNIQUE AS non_unique,COLUMN_NAME AS column_name,SEQ_IN_INDEX AS sequence_number FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX");
    $map=[];
    foreach ($columns as $column) $map[$column['table_name']][$column['column_name']]=true;
    return compact('tables','columns','keys','indexes','map');
}
function adbsHas(array $map, array $needs): bool {
    foreach ($needs as $table=>$cols) {
        if (!isset($map[$table])) return false;
        foreach ($cols as $col) if (!isset($map[$table][$col])) return false;
    }
    return true;
}
function adbsAnalytics(PDO $pdo, array $schema, array $period): array {
    $map=$schema['map']; $stats=[]; $reports=[]; $checks=[];
    $metrics=[
        ['Students', ['users'=>['role']], "SELECT COUNT(*) FROM users WHERE role='student'"],
        ['Central administrators', ['users'=>['role','id'],'admin_roles'=>['user_id']], "SELECT COUNT(*) FROM users u JOIN admin_roles a ON a.user_id=u.id WHERE u.role='admin'"],
        ['Organization memberships', ['organization_members'=>['organization_id']], 'SELECT COUNT(*) FROM organization_members'],
        ['Organization officer assignments', ['organization_officers'=>['organization_id']], 'SELECT COUNT(*) FROM organization_officers'],
        ['Active events', ['events'=>['archived_at']], 'SELECT COUNT(*) FROM events WHERE archived_at IS NULL'],
        ['Active organizations', ['organizations'=>['archived_at']], 'SELECT COUNT(*) FROM organizations WHERE archived_at IS NULL'],
        ['Approved listings', ['marketplace_products'=>['status','archived_at']], "SELECT COUNT(*) FROM marketplace_products WHERE status='approved' AND archived_at IS NULL"],
        ['Pending product listings', ['marketplace_products'=>['status','archived_at']], "SELECT COUNT(*) FROM marketplace_products WHERE status='pending' AND archived_at IS NULL"],
        ['Pending reservations', ['marketplace_reservations'=>['status']], "SELECT COUNT(*) FROM marketplace_reservations WHERE status='pending'"],
        ['Pending admin applications', ['admin_registration_requests'=>['status']], "SELECT COUNT(*) FROM admin_registration_requests WHERE status='pending'"],
    ];
    foreach ($metrics as [$name,$needs,$sql]) $stats[]=['label'=>$name,'value'=>adbsHas($map,$needs)?$pdo->query($sql)->fetchColumn():null];
    $definitions=[
        'reservation_status'=>['Reservations created in date range (current status)', ['Status','Reservations','Units','Recorded amount (PHP)'], ['marketplace_reservations'=>['created_at','status','quantity','total_price']], "SELECT status,COUNT(*) AS reservations,COALESCE(SUM(quantity),0) AS units,COALESCE(SUM(total_price),0) AS amount FROM marketplace_reservations WHERE created_at>=:from AND created_at<:until GROUP BY status ORDER BY status"],
        'completed_orders'=>['Completed orders by completion date', ['Date','Orders','Units','Recorded order value (PHP)'], ['marketplace_reservations'=>['completed_at','status','quantity','total_price']], "SELECT DATE(completed_at) AS day,COUNT(*) AS orders,COALESCE(SUM(quantity),0) AS units,COALESCE(SUM(total_price),0) AS amount FROM marketplace_reservations WHERE status='completed' AND completed_at>=:from AND completed_at<:until GROUP BY DATE(completed_at) ORDER BY day"],
        'attendance'=>['Attendance by event date (all registration history)', ['Event ID','Event','Event date','Registrations','Checked in','Attendance (%)'], ['events'=>['id','title','event_date'],'event_registrations'=>['id','event_id','checked_in_at']], "SELECT e.id,e.title,e.event_date,COUNT(r.id) AS registrations,COUNT(r.checked_in_at) AS attended,COALESCE(ROUND(100.0*COUNT(r.checked_in_at)/NULLIF(COUNT(r.id),0),2),0) AS attendance_rate FROM events e LEFT JOIN event_registrations r ON r.event_id=e.id WHERE e.event_date>=:from AND e.event_date<:until GROUP BY e.id,e.title,e.event_date ORDER BY e.event_date,e.id"],
        'inventory'=>['Current approved inventory (all dates)', ['Category','Listings','Available units','Listed stock value (PHP)'], ['marketplace_products'=>['category','status','archived_at','quantity','price']], "SELECT category,COUNT(*) AS listings,COALESCE(SUM(quantity),0) AS units,COALESCE(SUM(price*quantity),0) AS stock_value FROM marketplace_products WHERE status='approved' AND archived_at IS NULL GROUP BY category ORDER BY category"],
    ];
    foreach ($definitions as $id=>[$title,$headers,$needs,$sql]) {
        $isInventory=$id==='inventory';
        $available=adbsHas($map,$needs) && ($isInventory || $period['args']!==null);
        $reports[$id]=['title'=>$title,'headers'=>$headers,'available'=>$available,'rows'=>$available?adbsRows($pdo,$sql,$isInventory?[]:$period['args']):[]];
    }
    $rules=[
        ['Reservation totals inconsistent', ['marketplace_reservations'=>['quantity','unit_price','total_price']], 'SELECT COUNT(*) FROM marketplace_reservations WHERE quantity<=0 OR total_price<>quantity*unit_price'],
        ['Completed reservations missing completion timestamp', ['marketplace_reservations'=>['status','completed_at']], "SELECT COUNT(*) FROM marketplace_reservations WHERE status='completed' AND completed_at IS NULL"],
        ['Active reservations attached to unavailable listings', ['marketplace_reservations'=>['status','product_id'],'marketplace_products'=>['id','status','archived_at']], "SELECT COUNT(*) FROM marketplace_reservations r LEFT JOIN marketplace_products p ON p.id=r.product_id WHERE r.status IN ('pending','confirmed') AND (p.id IS NULL OR p.archived_at IS NOT NULL OR p.status<>'approved')"],
        ['Multiple presidents in one organization', ['organization_officers'=>['organization_id','officer_role']], "SELECT COUNT(*) FROM (SELECT organization_id FROM organization_officers WHERE officer_role='president' GROUP BY organization_id HAVING COUNT(*)>1) AS duplicates"],
        ['Self-reservations', ['marketplace_reservations'=>['buyer_id','seller_id']], 'SELECT COUNT(*) FROM marketplace_reservations WHERE buyer_id=seller_id'],
        ['Admin accounts without a central or organization role', ['users'=>['id','role'],'admin_roles'=>['user_id'],'organization_officers'=>['user_id']], "SELECT COUNT(*) FROM users u LEFT JOIN admin_roles a ON a.user_id=u.id WHERE u.role='admin' AND a.user_id IS NULL AND NOT EXISTS (SELECT 1 FROM organization_officers o WHERE o.user_id=u.id)"],
        ['Event registration records without a user or event', ['event_registrations'=>['user_id','event_id'],'users'=>['id'],'events'=>['id']], 'SELECT COUNT(*) FROM event_registrations r LEFT JOIN users u ON u.id=r.user_id LEFT JOIN events e ON e.id=r.event_id WHERE u.id IS NULL OR e.id IS NULL'],
    ];
    foreach ($rules as [$label,$needs,$sql]) $checks[]=['label'=>$label,'value'=>adbsHas($map,$needs)?$pdo->query($sql)->fetchColumn():null];
    $expected=['admin_password_setups','admin_roles','admin_registration_requests','announcements','audit_logs','email_verification_rate_limits','event_admin_assignments','event_registrations','events','marketplace_products','marketplace_reservations','notifications','organizations','student_email_verifications','users','organization_members','organization_officers','organization_programs','organization_notifications','profile_picture_requests'];
    $missing=array_values(array_diff($expected,array_keys($map)));
    $profilePresent=adbsHas($map,['users'=>['profile_picture']]);
    return compact('stats','reports','checks','missing','profilePresent');
}
function adbsCsvCell($value): string {
    $s=(string)$value;
    // Protect spreadsheet users from formula injection via user-entered event titles.
    if (preg_match('/^[\s\x00-\x1f]*[=+@-]|^[\t\r\n]/u',$s)) return "'".$s;
    return $s;
}

function adbsMermaid(array $schema): string {
    // Physical ERD, derived from actual foreign keys and unique indexes, not guessed joins.
    $tables=[]; foreach ($schema['tables'] as $t) $tables[$t['table_name']]=true;
    $fk=[]; $groups=[]; $unique=[]; $nullable=[]; $primary=[];
    foreach ($schema['keys'] as $k) {
        if (!isset($tables[$k['child_table']],$tables[$k['parent_table']])) continue;
        $fk[$k['child_table']][$k['child_column']]=true;
        $groups[$k['child_table']][$k['constraint_name']][]=$k;
    }
    foreach ($schema['indexes'] as $i) if ((int)$i['non_unique']===0 && $i['column_name']!==null) $unique[$i['table_name']][$i['index_name']][]=$i['column_name'];
    foreach ($schema['columns'] as $c) {
        $nullable[$c['table_name']][$c['column_name']]=$c['nullable']==='YES';
        if ($c['column_key']==='PRI') $primary[$c['table_name']][]=$c['column_name'];
    }
    $identifier=static function(string $s): string {
        // Standard OneDolphins identifiers are already safe Mermaid identifiers.
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$s)) return $s;
        return 'identifier_'.bin2hex($s);
    };
    $lines=['erDiagram'];
    foreach (array_keys($tables) as $t) {
        $lines[]='    '.$identifier($t).' {';
        foreach ($schema['columns'] as $c) {
            if ($c['table_name']!==$t) continue;
            $type=preg_match('/^[a-zA-Z]+/',$c['column_type'],$m)?$m[0]:'data';
            $keys=[];
            if ($c['column_key']==='PRI') $keys[]='PK';
            if (isset($fk[$t][$c['column_name']])) $keys[]='FK';
            if ($c['column_key']==='UNI' && !$keys) $keys[]='UK';
            $lines[]='        '.$type.' '.$identifier($c['column_name']).($keys?' '.implode(', ',$keys):'');
        }
        $lines[]='    }';
    }
    foreach ($groups as $child=>$constraints) foreach ($constraints as $constraint=>$parts) {
        $parent=$parts[0]['parent_table']; $childCols=array_column($parts,'child_column');
        $optional=false;
        foreach ($childCols as $col) if ($nullable[$child][$col]??false) $optional=true;
        $one=false;
        // Any unique key contained in the FK columns limits a parent to at most one child.
        foreach ($unique[$child]??[] as $indexCols) if ($indexCols && !array_diff($indexCols,$childCols)) { $one=true; break; }
        $identifying=!array_diff($childCols,$primary[$child]??[]);
        $lines[]='    '.$identifier($parent).' '.($optional?'|o':'||').($identifying?'--':'..').($one?'o|':'o{').' '.$identifier($child).' : "'.$identifier($constraint).'"';
    }
    return implode("\n",$lines)."\n";
}

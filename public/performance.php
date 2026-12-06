<?php
// Additive indexes and bounded listing helpers. No schema data is removed.
function performance_schema():void{
 global $db;
 $db->exec("CREATE INDEX IF NOT EXISTS idx_appointments_start ON appointments(starts,id);
 CREATE INDEX IF NOT EXISTS idx_appointments_active_staff ON appointments(staff_id,starts,ends) WHERE status IN ('Pendiente','Confirmada');
 CREATE INDEX IF NOT EXISTS idx_appointments_client ON appointments(client_id,starts);
 CREATE INDEX IF NOT EXISTS idx_cases_client ON cases(client_id,id);
 CREATE INDEX IF NOT EXISTS idx_cases_staff_status ON cases(staff_id,status);
 CREATE INDEX IF NOT EXISTS idx_tasks_case ON case_tasks(case_id,done);
 CREATE INDEX IF NOT EXISTS idx_tasks_staff ON case_tasks(staff_id,done,due);
 CREATE INDEX IF NOT EXISTS idx_actions_case_staff ON case_actions(case_id,staff_id);
 CREATE INDEX IF NOT EXISTS idx_finance_lines_doc ON finance_lines(doc_id);
 CREATE INDEX IF NOT EXISTS idx_finance_case_status ON finance_docs(case_id,kind,status);
 CREATE INDEX IF NOT EXISTS idx_finance_status ON finance_docs(kind,status);
 CREATE INDEX IF NOT EXISTS idx_case_expenses_case ON case_expenses(case_id);
 CREATE INDEX IF NOT EXISTS idx_document_requests_client ON document_requests(client_id,status);
 CREATE INDEX IF NOT EXISTS idx_uploads_status ON portal_uploads(status);
 CREATE INDEX IF NOT EXISTS idx_mail_pending ON mail_outbox(status,due,id);
 CREATE INDEX IF NOT EXISTS idx_clients_name ON clients(name,id);");
}
function bounded_page(int $count,int $size=50):array{
 $last=max(1,(int)ceil($count/$size));
 $page=filter_var($_GET['pg']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
 $page=min($last,$page);
 return [$page,$last,($page-1)*$size];
}
function page_navigation(int $count,int $page,int $last,array $params,int $size=50):void{
 echo '<div class="filter"><span class="muted">'.e($count).' registros · página '.e($page).' de '.e($last).'</span>';
 if($page>1)echo '<a href="?'.e(http_build_query($params+['pg'=>$page-1])).'">← Anterior</a>';
 if($page<$last)echo '<a href="?'.e(http_build_query($params+['pg'=>$page+1])).'">Siguiente →</a>';
 echo '</div>';
}
function registered_economy():array{
 // Separate aggregates prevent multiplication of lines by payments.
 $total=(int)q("SELECT coalesce(sum(l.base_cents+l.tax_cents-l.withholding_cents),0) FROM finance_lines l JOIN finance_docs d ON d.id=l.doc_id WHERE d.kind='Borrador de factura' AND d.status='Registrado'")->fetchColumn();
 $paid=(int)q("SELECT coalesce(sum(p.amount_cents),0) FROM finance_payments p JOIN finance_docs d ON d.id=p.doc_id WHERE d.kind='Borrador de factura' AND d.status='Registrado'")->fetchColumn();
 return [$total,$paid];
}
function cases_listing():array{
 $search=is_string($_GET['search']??null)?trim(substr($_GET['search'],0,150)):'';
 $where='';$params=[];
 if($search!==''){$where=' WHERE (instr(lower(x.title),lower(?))>0 OR instr(lower(c.name),lower(?))>0 OR CAST(x.id AS TEXT)=?)';$params=[$search,$search,$search];}
 $from=' FROM cases x JOIN clients c ON c.id=x.client_id JOIN staff s ON s.id=x.staff_id';
 $count=(int)q('SELECT count(*)'.$from.$where,$params)->fetchColumn();
 [$page,$last,$offset]=bounded_page($count);
 echo '<form method="get" class="filter"><input type="hidden" name="p" value="cases">'.field('search','Buscar expediente o cliente','text',false,$search).'<button>Buscar</button><a href="?p=cases">Limpiar</a></form>';
 page_navigation($count,$page,$last,['p'=>'cases','search'=>$search]);
 return rows('SELECT x.*,c.name client,s.name staff'.$from.$where.' ORDER BY x.id DESC LIMIT 50 OFFSET '.$offset,$params);
}
function appointment_listing(?string $date):array{
 $selected=filter_var($_GET['appointment']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
 $where=[];$params=[];
 if($selected){$where[]='a.id=?';$params[]=$selected;}
 elseif($date){$where[]='a.starts>=? AND a.starts<?';$params[]=$date;$params[]=(new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');}
 $filter=$where?' WHERE '.implode(' AND ',$where):'';
 $count=(int)q('SELECT count(*) FROM appointments a'.$filter,$params)->fetchColumn();
 [$page,$last,$offset]=bounded_page($count);
 $links=['p'=>'agenda'];if($date)$links['date']=$date;if($selected)$links['appointment']=$selected;
 foreach(['view','day','staff'] as $k)if(is_string($_GET[$k]??null))$links[$k]=$_GET[$k];
 page_navigation($count,$page,$last,$links);
 return rows('SELECT a.*,coalesce(c.name,a.contact_name) client,s.name service,t.name staff FROM appointments a LEFT JOIN clients c ON c.id=a.client_id JOIN services s ON s.id=a.service_id JOIN staff t ON t.id=a.staff_id'.$filter.' ORDER BY a.starts DESC,a.id DESC LIMIT 50 OFFSET '.$offset,$params);
}

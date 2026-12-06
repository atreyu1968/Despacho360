<?php
// Client CRM: private routes only.
function crm_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS client_profiles(client_id INTEGER PRIMARY KEY REFERENCES clients(id),kind TEXT NOT NULL DEFAULT 'Particular',trade_name TEXT,address TEXT,postal_code TEXT,city TEXT,province TEXT,country TEXT,tax_regime TEXT,notes TEXT);
 CREATE TABLE IF NOT EXISTS client_contacts(id INTEGER PRIMARY KEY,client_id INTEGER NOT NULL REFERENCES clients(id),name TEXT NOT NULL,role TEXT,email TEXT,phone TEXT);
 CREATE TABLE IF NOT EXISTS client_interactions(id INTEGER PRIMARY KEY,client_id INTEGER NOT NULL REFERENCES clients(id),at TEXT NOT NULL,channel TEXT NOT NULL,subject TEXT NOT NULL,notes TEXT);
 CREATE INDEX IF NOT EXISTS contacts_client ON client_contacts(client_id);
 CREATE INDEX IF NOT EXISTS interactions_client ON client_interactions(client_id,at);");
}
function crm_id():int{
 $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 return $id?(int)$id:0;
}
function crm_url(int $id,string $tab='summary'):string{return '?'.http_build_query(['p'=>'clients','id'=>$id,'tab'=>$tab]);}
function crm_action(string $action):never{
 global $db;
 $id=ident('client_id');
 $tab='summary';
 $db->exec('BEGIN IMMEDIATE');
 try{
  if(!q('SELECT 1 FROM clients WHERE id=?',[$id])->fetchColumn())throw new RuntimeException('Cliente inexistente.');
  if($action==='client_edit'){
   $tax=val('tax_id',30);
   if($tax!==''&&q("SELECT 1 FROM clients WHERE id<>? AND upper(replace(trim(tax_id),' ',''))=upper(replace(trim(?),' ',''))",[$id,$tax])->fetchColumn())throw new RuntimeException('Ya existe otro cliente con este identificador fiscal.');
   q('UPDATE clients SET name=?,email=?,phone=?,tax_id=? WHERE id=?',[req('name'),email(),val('phone',40),$tax,$id]);
   q("INSERT INTO client_profiles(client_id,kind,trade_name,address,postal_code,city,province,country,tax_regime,notes) VALUES(?,?,?,?,?,?,?,?,?,?) ON CONFLICT(client_id) DO UPDATE SET kind=excluded.kind,trade_name=excluded.trade_name,address=excluded.address,postal_code=excluded.postal_code,city=excluded.city,province=excluded.province,country=excluded.country,tax_regime=excluded.tax_regime,notes=excluded.notes",[$id,choice('kind',['Particular','Autónomo','Sociedad','Entidad']),val('trade_name'),val('address',300),val('postal_code',15),val('city'),val('province'),val('country'),choice('tax_regime',['Sin especificar','IGIC','IVA','Otro']),val('notes',5000)]);
   $tab='data';
  }elseif($action==='contact_save'){
   $contact=val('contact_id',20);
   $fields=[req('name'),val('role'),email(),val('phone',40)];
   if($contact==='')q('INSERT INTO client_contacts(client_id,name,role,email,phone) VALUES(?,?,?,?,?)',array_merge([$id],$fields));
   else{
    $contactId=ident('contact_id');
    if(!q('SELECT 1 FROM client_contacts WHERE id=? AND client_id=?',[$contactId,$id])->fetchColumn())throw new RuntimeException('Contacto inexistente.');
    q('UPDATE client_contacts SET name=?,role=?,email=?,phone=? WHERE id=? AND client_id=?',array_merge($fields,[$contactId,$id]));
   }
   $tab='contacts';
  }elseif($action==='contact_remove'){
   q('DELETE FROM client_contacts WHERE id=? AND client_id=?',[ident('contact_id'),$id]);$tab='contacts';
  }elseif($action==='interaction_add'){
   q('INSERT INTO client_interactions(client_id,at,channel,subject,notes) VALUES(?,?,?,?,?)',[$id,date('Y-m-d H:i'),choice('channel',['Llamada','Correo','Reunión','Visita','Otro']),req('subject'),val('notes',5000)]);
   $tab='interactions';
  }else throw new RuntimeException('Operación no disponible.');
  audit($action,'clients',$id);$db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Ficha de cliente actualizada.';
 header('Location: '.crm_url($id,$tab),true,303);exit;
}
function crm_select(string $name,string $label,array $values,string $current):string{
 $opts='';foreach($values as $v)$opts.='<option '.($v===$current?'selected':'').'>'.e($v).'</option>';
 return selectField($name,$label,$opts);
}
function crm_hidden(int $id):string{return '<input type="hidden" name="client_id" value="'.e($id).'">';}
function render_crm():void{
 $id=crm_id();
 if(!$id){render_client_list();return;}
 $c=q("SELECT c.*,coalesce(p.kind,'Particular') kind,p.trade_name,p.address,p.postal_code,p.city,p.province,p.country,p.tax_regime,p.notes FROM clients c LEFT JOIN client_profiles p ON p.client_id=c.id WHERE c.id=?",[$id])->fetch();
 if(!$c){echo '<section>Cliente no encontrado. <a href="?p=clients">Volver</a></section>';return;}
 $tabs=['summary'=>'Resumen','data'=>'Datos y fiscalidad','contacts'=>'Contactos','appointments'=>'Citas','cases'=>'Expedientes','interactions'=>'Comunicaciones','documents'=>'Documentos','finance'=>'Economía','contracts'=>'Contratos'];
 $tab=is_string($_GET['tab']??null)&&isset($tabs[$_GET['tab']])?$_GET['tab']:'summary';
 echo '<p><a href="?p=clients">← Directorio de clientes</a></p><section class="crm-hero"><div class="crm-avatar">'.e(mb_safe_initial($c['name'])).'</div><div><span class="eyebrow">CLIENTE '.e(sprintf('%06d',$id)).' · '.e($c['kind']).'</span><h1>'.e($c['name']).'</h1><p>'.e(implode(' · ',array_filter([$c['tax_id'],$c['email'],$c['phone']]))).'</p></div><a class="button" href="'.e(crm_url($id,'data')).'">Editar ficha</a></section><nav class="crm-tabs">';
 foreach($tabs as $k=>$label)echo '<a class="cal-tab '.($tab===$k?'selected':'').'" href="'.e(crm_url($id,$k)).'">'.e($label).'</a>';
 echo '</nav>';
 if($tab==='summary'){
  echo '<div class="metrics">';
  foreach(['Citas'=>'appointments','Expedientes'=>'cases','Contactos'=>'client_contacts','Comunicaciones'=>'client_interactions'] as $label=>$table){
   $n=q("SELECT count(*) FROM $table WHERE client_id=?",[$id])->fetchColumn();
   echo '<article><small>'.e($label).'</small><strong>'.e($n).'</strong></article>';
  }
  echo '</div><section><h2>Datos principales</h2><dl class="crm-details">';
  foreach(['Nombre comercial'=>'trade_name','NIF / CIF'=>'tax_id','Correo'=>'email','Teléfono'=>'phone','Dirección fiscal'=>'address','Localidad'=>'city','Provincia'=>'province','Código postal'=>'postal_code','País'=>'country','Fiscalidad'=>'tax_regime'] as $label=>$k)echo '<div><dt>'.e($label).'</dt><dd>'.e($c[$k]?:'—').'</dd></div>';
  echo '</dl></section><section><h2>Últimas comunicaciones</h2>';table(['Fecha','Canal','Asunto'],rows('SELECT at,channel,subject FROM client_interactions WHERE client_id=? ORDER BY id DESC LIMIT 5',[$id]));echo '</section>';
 }elseif($tab==='data'){
  echo '<section><h2>Datos identificativos y fiscales</h2>'.form('client_edit').crm_hidden($id).crm_select('kind','Tipo de cliente',['Particular','Autónomo','Sociedad','Entidad'],$c['kind']);
  foreach(['name'=>'Nombre o razón social','trade_name'=>'Nombre comercial','tax_id'=>'NIF / CIF','email'=>'Correo','phone'=>'Teléfono','address'=>'Dirección fiscal','postal_code'=>'Código postal','city'=>'Localidad','province'=>'Provincia','country'=>'País'] as $k=>$label)echo field($k,$label,$k==='email'?'email':($k==='phone'?'tel':'text'),$k==='name',(string)$c[$k]);
  echo crm_select('tax_regime','Fiscalidad',['Sin especificar','IGIC','IVA','Otro'],$c['tax_regime']?:'Sin especificar').'<label class="crm-wide">Observaciones internas<textarea name="notes" maxlength="5000">'.e($c['notes']).'</textarea></label><button>Guardar cambios</button></form></section>';
 }elseif($tab==='contacts'){
  echo '<section><h2>Nuevo contacto</h2>'.crm_contact_form($id,[]).'</section><section><h2>Personas de contacto</h2>';
  foreach(rows('SELECT * FROM client_contacts WHERE client_id=? ORDER BY name',[$id]) as $r){
   echo '<article class="record"><strong>'.e($r['name']).'</strong><p>'.e($r['role'].' · '.$r['email'].' · '.$r['phone']).'</p><details><summary>Editar contacto</summary>'.crm_contact_form($id,$r).'</details>'.form('contact_remove').crm_hidden($id).'<input type="hidden" name="contact_id" value="'.e($r['id']).'"><button class="secondary-button">Eliminar contacto</button></form></article>';
  }echo '</section>';
 }elseif($tab==='appointments'){
  echo '<section><h2>Historial de citas</h2><a class="button" href="?p=agenda&amp;client='.e($id).'">Nueva cita</a><div class="table"><table><thead><tr><th>Fecha</th><th>Servicio</th><th>Profesional</th><th>Estado</th><th>Detalle</th></tr></thead><tbody>';
  foreach(rows('SELECT a.id,a.starts,a.status,s.name service,t.name staff FROM appointments a JOIN services s ON s.id=a.service_id JOIN staff t ON t.id=a.staff_id WHERE a.client_id=? ORDER BY a.starts DESC',[$id]) as $r)echo '<tr><td>'.e($r['starts']).'</td><td>'.e($r['service']).'</td><td>'.e($r['staff']).'</td><td>'.e($r['status']).'</td><td><a href="?p=agenda#cita-'.e($r['id']).'">Ver cita</a></td></tr>';
  echo '</tbody></table></div></section>';
 }elseif($tab==='cases'){
  echo '<section><h2>Expedientes del cliente</h2><a class="button" href="?p=cases&amp;client='.e($id).'">Abrir expediente</a>';table(['Código','Asunto','Responsable','Estado','Vencimiento'],rows("SELECT printf('EXP-%06d',x.id),x.title,t.name,x.status,x.due FROM cases x JOIN staff t ON t.id=x.staff_id WHERE x.client_id=? ORDER BY x.id DESC",[$id]));echo '</section>';
 }elseif($tab==='contracts'){
  echo '<section><h2>Contratos del cliente</h2><a class="button" href="?p=contracts&amp;client='.e($id).'">Gestionar contratos</a>';table(['Servicio','Primer mes','Último mes','Estado','Cuota base mensual'],array_map(fn($r)=>[$r['title'],$r['first_month'],$r['last_month']?:'Indefinido',$r['status'],finance_money($r['amount_cents'])],rows('SELECT * FROM service_contracts WHERE client_id=? ORDER BY id DESC',[$id])));echo '</section>';
 }elseif($tab==='finance'){
  echo '<section><h2>Gestión económica del cliente</h2><a class="button" href="?p=finance&amp;client='.e($id).'">Abrir gestión económica</a>';table(['Referencia','Tipo','Estado','Fecha'],rows("SELECT id,kind,status,created FROM finance_docs WHERE client_id=? ORDER BY id DESC",[$id]));echo '</section>';
 }elseif($tab==='documents'){
  echo '<section><h2>Documentación del cliente</h2><a class="button" href="?p=documents&amp;client='.e($id).'">Gestionar archivo documental</a>';table(['Título','Categoría','Fecha'],rows('SELECT title,category,created FROM documents WHERE client_id=? ORDER BY id DESC',[$id]));echo '</section>';
 }else{
  echo '<section><h2>Registrar comunicación</h2>'.form('interaction_add').crm_hidden($id).selectField('channel','Canal',enums(['Llamada','Correo','Reunión','Visita','Otro'])).field('subject','Asunto').'<label class="crm-wide">Observaciones<textarea name="notes" maxlength="5000"></textarea></label><button>Registrar</button></form></section><section><h2>Historial de comunicaciones</h2>';
  foreach(rows('SELECT * FROM client_interactions WHERE client_id=? ORDER BY id DESC',[$id]) as $r)echo '<article class="record"><strong>'.e($r['subject']).'</strong><p>'.e($r['at'].' · '.$r['channel']).'</p><p>'.e($r['notes']).'</p></article>';
  echo '</section>';
 }
}
function mb_safe_initial(string $name):string{return function_exists('mb_substr')?mb_strtoupper(mb_substr($name,0,1)):strtoupper(substr($name,0,1));}
function crm_contact_form(int $id,array $r):string{
 return form('contact_save').crm_hidden($id).'<input type="hidden" name="contact_id" value="'.e($r['id']??'').'">'.field('name','Nombre','text',true,$r['name']??'').field('role','Cargo o relación','text',false,$r['role']??'').field('email','Correo','email',false,$r['email']??'').field('phone','Teléfono','tel',false,$r['phone']??'').'<button>Guardar contacto</button></form>';
}
function render_client_list():void{
 $search=is_string($_GET['q']??null)?trim(substr($_GET['q'],0,200)):'';
 $pattern='%'.$search.'%';
 $page=max(1,min(100000,(int)(is_scalar($_GET['pg']??null)?$_GET['pg']:1)));$limit=30;$offset=($page-1)*$limit;
 $where=" WHERE c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.tax_id LIKE ? OR p.trade_name LIKE ?";
 $params=array_fill(0,5,$pattern);$from=" FROM clients c LEFT JOIN client_profiles p ON p.client_id=c.id";
 $total=(int)q('SELECT count(*)'.$from.$where,$params)->fetchColumn();
 $list=rows("SELECT c.*,coalesce(p.kind,'Particular') kind".$from.$where." ORDER BY c.name,c.id LIMIT $limit OFFSET $offset",$params);
 echo '<h1>Clientes</h1><section><h2>Nuevo cliente</h2>'.form('client').field('name','Nombre o razón social').field('email','Correo','email',false).field('phone','Teléfono','tel',false).field('tax_id','NIF / CIF','text',false).'<button>Guardar</button></form></section><section><h2>Directorio de clientes</h2><form method="get"><input type="hidden" name="p" value="clients">'.field('q','Buscar nombre, NIF, correo o teléfono','search',false,$search).'<button>Buscar</button><a href="?p=clients">Limpiar</a></form><p class="muted">'.e($total).' clientes encontrados</p><div class="table"><table><thead><tr><th>Código</th><th>Cliente</th><th>Tipo</th><th>NIF / CIF</th><th>Correo</th><th>Teléfono</th><th>Ficha</th></tr></thead><tbody>';
 foreach($list as $r)echo '<tr><td>'.e(sprintf('%06d',$r['id'])).'</td><td><a href="'.e(crm_url((int)$r['id'])).'">'.e($r['name']).'</a></td><td>'.e($r['kind']).'</td><td>'.e($r['tax_id']).'</td><td>'.e($r['email']).'</td><td>'.e($r['phone']).'</td><td><a href="'.e(crm_url((int)$r['id'])).'">Abrir ficha →</a></td></tr>';
 if(!$list)echo '<tr><td colspan="7">No hay clientes que coincidan.</td></tr>';
 echo '</tbody></table></div><div class="calendar-actions">';
 if($page>1)echo '<a class="cal-tab" href="?'.e(http_build_query(['p'=>'clients','q'=>$search,'pg'=>$page-1])).'">Anterior</a>';
 if($offset+$limit<$total)echo '<a class="cal-tab" href="?'.e(http_build_query(['p'=>'clients','q'=>$search,'pg'=>$page+1])).'">Siguiente</a>';
 echo '</div></section>';
}

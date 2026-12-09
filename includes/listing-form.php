<?php
$actor=require_role('owner','admin'); $isAdmin=$actor['role']==='admin'; $id=(int)get('id');
$existing=$id ? listing($id) : null;
if ($id && (!$existing || !can_manage($existing))) abort_page(404,'Listing not found or not yours to edit.');
$defaults=['name'=>'','location'=>'','exact_address'=>'','university_id'=>'','room_type_id'=>'','monthly_rent'=>'','capacity'=>'','available_slots'=>'','description'=>'','house_rules'=>'','curfew'=>'','security_info'=>'','contact_number'=>'','map_url'=>'','is_active'=>1,'owner_id'=>$isAdmin ? '' : $actor['id']];
$data=$existing ?? $defaults; $errors=[]; $remove=[];
$amenityIds=$id ? array_column(rows('SELECT amenity_id FROM dormitory_amenities WHERE dormitory_id=?',[$id]),'amenity_id') : [];
$images=$id ? rows('SELECT id,file_path,is_public FROM dormitory_images WHERE dormitory_id=? ORDER BY id',[$id]) : [];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    foreach ($defaults as $key=>$unused) $data[$key]=post($key);
    $data['owner_id']=$isAdmin ? (int)post('owner_id') : $actor['id'];
    $data['is_active']=post('is_active')==='1' ? 1 : 0;
    $amenityIds=array_values(array_unique(array_map('intval',is_array($_POST['amenities'] ?? null) ? $_POST['amenities'] : [])));
    $remove=array_values(array_unique(array_map('intval',is_array($_POST['remove_images'] ?? null) ? $_POST['remove_images'] : [])));
    foreach (['name'=>160,'location'=>120,'exact_address'=>255,'description'=>5000,'house_rules'=>5000,'curfew'=>255,'security_info'=>5000,'contact_number'=>30] as $key=>$max) {
        if ($data[$key]==='') $errors[$key]='This field is required.';
        elseif (strlen($data[$key])>$max) $errors[$key]='Shorten this to ' . $max . ' bytes or fewer.';
    }
    if (!preg_match('/^[0-9+() .-]{7,30}$/D',$data['contact_number'])) $errors['contact_number'] ??= 'Enter a valid contact number.';
    $rent=decimal($data['monthly_rent']); if (!$rent) $errors['monthly_rent']='Rent must be greater than zero, with at most two decimal places.';
    foreach (['capacity','available_slots'] as $key) if (!preg_match('/^(0|[1-9][0-9]{0,4})$/D',$data[$key])) $errors[$key]='Enter a whole number from 0 to 99,999.';
    if ((int)$data['available_slots']>(int)$data['capacity']) $errors['available_slots'] ??= 'Available slots cannot exceed capacity.';
    foreach (['university_id'=>'universities','room_type_id'=>'room_types'] as $key=>$table) if (!scalar("SELECT COUNT(*) FROM $table WHERE id=?",[(int)$data[$key]])) $errors[$key]='Select a valid ' . str_replace('_',' ',str_replace('_id','',$key)) . '.';
    if (!scalar("SELECT COUNT(*) FROM users WHERE id=? AND role='owner' AND status='active'",[$data['owner_id']])) $errors['owner_id']='Select an active owner.';
    $validAmenities=array_map('intval',array_column(rows('SELECT id FROM amenities'),'id'));
    if (!$amenityIds || array_diff($amenityIds,$validAmenities)) $errors['amenities']='Choose at least one valid amenity.';
    if ($data['map_url']!=='' && (strlen($data['map_url'])>1000 || !filter_var($data['map_url'],FILTER_VALIDATE_URL) || strtolower((string)parse_url($data['map_url'],PHP_URL_SCHEME))!=='https')) $errors['map_url']='Map link must be a valid HTTPS URL or left blank.';
    $knownImages=array_map('intval',array_column($images,'id'));
    if (array_diff($remove,$knownImages)) $errors['images']='You can only remove images from this listing.';
    $uploads=[]; $fileSet=$_FILES['images'] ?? null;
    if ($fileSet && is_array($fileSet['error'])) foreach ($fileSet['error'] as $k=>$error) {
        if ($error===UPLOAD_ERR_NO_FILE) continue;
        if ($error!==UPLOAD_ERR_OK) { $errors['images'] ??= 'An image could not be uploaded. Check the file type and size, then try again.'; continue; }
        $tmp=$fileSet['tmp_name'][$k]; $size=$fileSet['size'][$k];
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp); $dimensions=@getimagesize($tmp);
        if (!is_uploaded_file($tmp) || $size>5*1024*1024 || !in_array($mime,['image/jpeg','image/png','image/webp'],true) || !$dimensions || $dimensions[0]*$dimensions[1]>24000000 || ($dimensions['mime'] ?? '')!==$mime) { $errors['images'] ??= 'Images must be genuine JPEG, PNG, or WebP files, at most 5 MB and 24 megapixels.'; continue; }
        $uploads[]=['tmp'=>$tmp,'mime'=>$mime,'extension'=>['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]];
    }
    $count=count($images)-count($remove)+count($uploads);
    if ($count<1 || $count>8) $errors['images'] ??= 'Keep between one and eight images on your listing.';
    if (!$errors) {
        $savedPaths=[]; $pdo=db(); $pdo->beginTransaction();
        try {
            if ($id) {
                $locked=one('SELECT * FROM dormitories WHERE id=? FOR UPDATE',[$id]);
                if (!$locked || $locked['deleted_at'] || (!$isAdmin && (int)$locked['owner_id']!==(int)$actor['id'])) throw new DomainException('This listing is no longer editable.');
            }
            $columns=array_keys($defaults); $values=[]; foreach ($columns as $column) $values[]=$column==='monthly_rent' ? $rent : $data[$column];
            if ($id) query('UPDATE dormitories SET ' . implode(',',array_map(fn($c)=>$c . '=?',$columns)) . ",status='pending',rejection_reason=NULL WHERE id=?",[...$values,$id]);
            else { query('INSERT INTO dormitories (' . implode(',',$columns) . ') VALUES (' . implode(',',array_fill(0,count($columns),'?')) . ')',$values); $id=(int)$pdo->lastInsertId(); }
            foreach ($remove as $imageId) query('DELETE FROM dormitory_images WHERE id=? AND dormitory_id=?',[$imageId,$id]);
            foreach ($uploads as $upload) {
                if (db_setting('DORMFINDER_STORAGE_DRIVER','file')==='database') {
                    // Hosts without a durable disk keep the image bytes in the database; image.php serves them.
                    $bytes=file_get_contents($upload['tmp']); if ($bytes===false) throw new RuntimeException('Could not read the uploaded image.');
                    query('INSERT INTO dormitory_images (dormitory_id,file_path,image_data,image_mime,is_public) VALUES (?,?,?,?,0)',[$id,'database:' . bin2hex(random_bytes(20)) . '.' . $upload['extension'],$bytes,$upload['mime']]);
                    continue;
                }
                $path='uploads/dormitories/' . bin2hex(random_bytes(20)) . '.' . $upload['extension'];
                if (!move_uploaded_file($upload['tmp'],ROOT . '/' . $path)) throw new RuntimeException('Could not store the uploaded image.');
                $savedPaths[]=$path; query('INSERT INTO dormitory_images (dormitory_id,file_path,is_public) VALUES (?,?,0)',[$id,$path]);
            }
            query('UPDATE dormitory_images SET is_public=0 WHERE dormitory_id=?',[$id]);
            $first=scalar('SELECT MIN(id) FROM dormitory_images WHERE dormitory_id=?',[$id]);
            query('UPDATE dormitory_images SET is_public=1 WHERE id=?',[$first]);
            query('DELETE FROM dormitory_amenities WHERE dormitory_id=?',[$id]);
            foreach ($amenityIds as $amenity) query('INSERT INTO dormitory_amenities VALUES (?,?)',[$id,$amenity]);
            log_activity('listing.submit','Listing #' . $id . ' submitted for review'); $pdo->commit();
            // Removed files are kept private on disk for recovery; no public URL serves them.
            flash('Listing submitted for review.'); redirect($isAdmin ? 'admin/dormitories.php' : 'owner/listings.php');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach ($savedPaths as $path) if (is_file(ROOT . '/' . $path)) unlink(ROOT . '/' . $path);
            throw $ex;
        }
    }
}
$title = $existing ? 'Edit listing' : 'Add a listing';
require __DIR__ . '/dashboard-start.php';
[$amenityAttributes, $amenityFeedback] = field_feedback('amenities', 'Select at least one amenity.', $errors['amenities'] ?? '');
$photoHint = 'Keep 1 to 8 photos. Use JPEG, PNG, or WebP, up to 5 MB per photo. The first photo is the public preview.';
if (!empty($uploads)) $photoHint .= ' Choose your new photos again before submitting.';
[$photoAttributes, $photoFeedback] = field_feedback('images', $photoHint, $errors['images'] ?? '');
?>
<p><?= $existing && is_public($existing)
    ? 'Submitting changes temporarily removes this listing from search until it is approved again.'
    : 'An administrator reviews your listing before it can appear in search.' ?></p>
<form class="panel listing-form" method="post" enctype="multipart/form-data">
    <?= csrf() ?>
    <?php if ($errors): ?>
        <p class="alert alert-danger" role="alert"><?= !$isAdmin && isset($errors['owner_id'])
            ? 'Your account must be active to submit a listing.'
            : 'Check the fields marked with errors and submit again.' ?></p>
    <?php endif; ?>

    <section class="listing-section" aria-labelledby="listing-details">
        <h2 class="listing-section-title" id="listing-details">Listing details</h2>
        <?php
        if ($isAdmin) {
            select_field('Listing owner', 'owner_id', rows("SELECT id,name FROM users WHERE role='owner' AND status='active' ORDER BY name"), $data['owner_id'], true, 'Choose an owner', $errors['owner_id'] ?? '');
        }
        ?>
        <div class="form-grid">
            <?php
            field('Dormitory name', 'name', $data['name'], 'text', 'required maxlength="160" placeholder="e.g., Campus Corner Dormitory"', $errors['name'] ?? '');
            field('Neighborhood', 'location', $data['location'], 'text', 'required maxlength="120" placeholder="e.g., Sanciangko, Cebu City"', $errors['location'] ?? '');
            select_field('Nearby university', 'university_id', rows('SELECT * FROM universities ORDER BY name'), $data['university_id'], true, 'Choose a university', $errors['university_id'] ?? '');
            select_field('Room type', 'room_type_id', rows('SELECT * FROM room_types ORDER BY name'), $data['room_type_id'], true, 'Choose a room type', $errors['room_type_id'] ?? '');
            ?>
        </div>
        <div class="form-grid listing-numbers">
            <?php
            field('Monthly rent (₱)', 'monthly_rent', $data['monthly_rent'], 'number', 'required min="0.01" max="99999999.99" step="0.01" inputmode="decimal" placeholder="e.g., 3500"', $errors['monthly_rent'] ?? '');
            field('Total capacity', 'capacity', $data['capacity'], 'number', 'required min="0" max="99999" step="1" inputmode="numeric" placeholder="e.g., 12"', $errors['capacity'] ?? '');
            field('Available slots', 'available_slots', $data['available_slots'], 'number', 'required min="0" max="99999" step="1" inputmode="numeric" placeholder="e.g., 3"', $errors['available_slots'] ?? '');
            ?>
        </div>
        <?php textarea_field('Description', 'description', $data['description'],
            placeholder: 'e.g., Furnished shared room with a study desk near UC Main.',
            error: $errors['description'] ?? ''); ?>
    </section>

    <section class="listing-section" aria-labelledby="listing-private">
        <h2 class="listing-section-title" id="listing-private">Details visible after unlock</h2>
        <p class="listing-section-intro">Students can see these details after they unlock your listing.</p>
        <div class="form-grid">
            <?php
            field('Exact address', 'exact_address', $data['exact_address'], 'text', 'required maxlength="255" placeholder="e.g., 24 Sample Lane, Cebu City"', $errors['exact_address'] ?? '');
            field('Contact number', 'contact_number', $data['contact_number'], 'tel', 'required maxlength="30" placeholder="e.g., 09XX XXX XXXX"', $errors['contact_number'] ?? '');
            field('Curfew', 'curfew', $data['curfew'], 'text', 'required maxlength="255" placeholder="e.g., 10:00 PM or No curfew"', $errors['curfew'] ?? '');
            field('Map link (optional)', 'map_url', $data['map_url'], 'url', 'maxlength="1000" placeholder="https://maps.app.goo.gl/…"', $errors['map_url'] ?? '');
            ?>
        </div>
        <div class="form-grid">
            <?php
            textarea_field('House rules', 'house_rules', $data['house_rules'],
                placeholder: 'e.g., Quiet hours start at 10 PM. Visitors must sign in.',
                error: $errors['house_rules'] ?? '');
            textarea_field('Security and access', 'security_info', $data['security_info'],
                placeholder: 'e.g., Keyed entrance and CCTV in common areas.',
                hint: 'Describe how residents enter and any security measures they should know about.',
                error: $errors['security_info'] ?? '');
            ?>
        </div>
    </section>

    <section class="listing-section" aria-labelledby="listing-amenities">
        <fieldset id="amenities"<?= $amenityAttributes ?>>
            <legend class="listing-section-title" id="listing-amenities">Amenities</legend>
            <?= $amenityFeedback ?>
            <div class="listing-amenities">
                <?php foreach (rows('SELECT * FROM amenities ORDER BY name') as $amenity): ?>
                    <label class="check-label listing-check">
                        <input type="checkbox" name="amenities[]" value="<?= (int)$amenity['id'] ?>" <?= in_array($amenity['id'], $amenityIds) ? 'checked' : '' ?>>
                        <span><?= e($amenity['name']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>
    </section>

    <section class="listing-section" aria-labelledby="listing-photos">
        <h2 class="listing-section-title" id="listing-photos">Photos</h2>
        <div class="form-field">
            <label for="images"><?= $images ? 'Add photos (optional)' : 'Upload room photos' ?></label>
            <input class="form-control" type="file" id="images" name="images[]" multiple accept="image/jpeg,image/png,image/webp"<?= $photoAttributes ?> <?= !$images ? 'required' : '' ?>>
            <?= $photoFeedback ?>
        </div>
        <?php if ($images): ?>
            <div class="image-manager">
                <?php foreach ($images as $index => $im): ?>
                    <label>
                        <img src="<?= image_url((int)$im['id']) ?>" alt="Current listing photo <?= $index + 1 ?>">
                        <span><input type="checkbox" name="remove_images[]" value="<?= (int)$im['id'] ?>" <?= in_array((int)$im['id'], $remove, true) ? 'checked' : '' ?>> Remove photo <?= $index + 1 ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <div class="listing-section listing-actions">
        <label class="check-label listing-check">
            <input type="checkbox" name="is_active" value="1" <?= $data['is_active'] ? 'checked' : '' ?>>
            <span>Make the listing public after approval</span>
        </label>
        <button class="btn btn-primary" type="submit" data-loading-label="Submitting for review…"><span data-submit-label>Submit for review</span></button>
    </div>
</form>
<?php require __DIR__ . '/dashboard-end.php'; ?>

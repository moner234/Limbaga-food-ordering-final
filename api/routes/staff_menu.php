<?php
declare(strict_types=1);

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\Regex;
use MongoDB\BSON\UTCDateTime;

const MENU_UPLOAD_DIR = __DIR__ . '/../public/uploads/menu/';

/** Validate and store an uploaded photo. Returns the new file name, or null if none was chosen. */
function save_photo(?array $f): ?string
{
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new HttpError(422, 'Photo upload failed. Try a smaller file.');
    }
    if ($f['size'] > 2 * 1024 * 1024) {
        throw new HttpError(422, 'Photo must be 2 MB or smaller.');
    }
    $info = @getimagesize($f['tmp_name']);
    $ext  = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
    if (!$ext) {
        throw new HttpError(422, 'Photo must be a JPG, PNG, or WebP image.');
    }
    if (!is_dir(MENU_UPLOAD_DIR)) {
        mkdir(MENU_UPLOAD_DIR, 0775, true);
    }
    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], MENU_UPLOAD_DIR . $name)) {
        throw new HttpError(500, 'Could not save the photo.');
    }
    return $name;
}

function delete_photo(?string $name): void
{
    if ($name && preg_match('/^[a-f0-9]{16}\.(jpg|png|webp)$/', $name)) {
        @unlink(MENU_UPLOAD_DIR . $name);
    }
}

/** Shared by create and update. Returns the item in API form. */
function save_menu_item(?array $existing): array
{
    $b     = body();
    $menu  = col('menu_items');
    $name  = field($b, 'name');
    $cat   = field($b, 'category');
    $price = $b['price'] ?? '';
    $desc  = field($b, 'description');
    $avail = flag($b['available'] ?? '');

    if ($name === '' || mb_strlen($name) > 50) {
        throw new HttpError(422, 'Item name is required (max 50 characters).');
    }
    if (!in_array($cat, MENU_CATEGORIES, true)) {
        throw new HttpError(422, 'Choose a category.');
    }
    if (!is_numeric($price) || (float) $price < 0) {
        throw new HttpError(422, 'Enter a valid price.');
    }
    if (mb_strlen($desc) > 100) {
        throw new HttpError(422, 'Description is too long (max 100 characters).');
    }

    $dup = ['name' => new Regex('^' . preg_quote($name, '/') . '$', 'i')];
    if ($existing) {
        $dup['_id'] = ['$ne' => $existing['_id']];
    }
    if ($menu->findOne($dup)) {
        throw new HttpError(409, 'An item with that name already exists.');
    }

    $oldImage = $existing['image'] ?? null;
    $image    = $oldImage;
    $newFile  = save_photo($_FILES['photo'] ?? null);
    if ($newFile) {
        $image = $newFile;
    } elseif (flag($b['remove_photo'] ?? '')) {
        $image = null;
    }

    $doc = ['name' => $name, 'category' => $cat, 'price' => round((float) $price, 2),
            'description' => $desc, 'available' => $avail, 'image' => $image];

    if ($existing) {
        $menu->updateOne(['_id' => $existing['_id']], ['$set' => $doc + ['updated_at' => new UTCDateTime()]]);
        $doc['_id'] = $existing['_id'];
    } else {
        $res        = $menu->insertOne($doc + ['created_at' => new UTCDateTime()]);
        $doc['_id'] = $res->getInsertedId();
    }
    if ($oldImage && $oldImage !== $image) {
        delete_photo($oldImage);
    }
    return menu_out($doc);
}

// Menu management: Admin and Manager.
// Photos are uploaded as multipart/form-data. PHP only parses multipart on POST,
// so updating an item is POST /staff/menu/{id} rather than PUT.
return function (Router $r): void {

    $r->add('GET', '/staff/menu', function () {
        auth_staff(['Admin', 'Manager']);
        $q  = trim((string) ($_GET['q'] ?? ''));
        $fc = (string) ($_GET['cat'] ?? '');
        $fs = (string) ($_GET['status'] ?? '');

        $filter = [];
        if ($q !== '') {
            $filter['name'] = new Regex(preg_quote($q, '/'), 'i');
        }
        if (in_array($fc, MENU_CATEGORIES, true)) {
            $filter['category'] = $fc === 'Drinks' ? ['$in' => ['Drinks', 'Drink']] : $fc;
        }
        if ($fs === 'Available') {
            $filter['available'] = true;
        }
        if ($fs === 'Unavailable') {
            $filter['available'] = false;
        }
        $items = col('menu_items')->find($filter, ['sort' => ['category' => 1, 'name' => 1]]);
        return ['items' => array_map('menu_out', iterator_to_array($items, false))];
    });

    $r->add('POST', '/staff/menu', function () {
        auth_staff(['Admin', 'Manager']);
        respond(['item' => save_menu_item(null)], 201);
    });

    $r->add('POST', '/staff/menu/{id}', function (array $p) {
        auth_staff(['Admin', 'Manager']);
        $existing = col('menu_items')->findOne(['_id' => oid($p['id'], 'Item')]);
        if (!$existing) {
            throw new HttpError(404, 'Item not found.');
        }
        return ['item' => save_menu_item($existing)];
    });

    $r->add('DELETE', '/staff/menu/{id}', function (array $p) {
        auth_staff(['Admin', 'Manager']);
        $menu = col('menu_items');
        $item = $menu->findOne(['_id' => oid($p['id'], 'Item')]);
        if ($item) {
            $menu->deleteOne(['_id' => $item['_id']]);
            delete_photo($item['image'] ?? null);
        }
        return ['ok' => true];
    });
};

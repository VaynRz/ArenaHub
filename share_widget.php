<?php

declare(strict_types=1);

function renderShareButton(
    string $path,
    string $title,
    string $text = '',
    string $label = 'Bagikan',
    string $align = 'right',
    string $image = ''
): string {
    $safePath  = e($path);
    $safeTitle = e($title);
    $safeText  = e($text);
    $safeLabel = e($label);
    $alignAttr = $align === 'left' ? 'left' : 'right';

    return '<button type="button"'
        . ' class="ah-share-btn"'
        . ' data-share-path="' . $safePath . '"'
        . ' data-share-title="' . $safeTitle . '"'
        . ' data-share-text="' . $safeText . '"'
        . ' data-share-align="' . $alignAttr . '"'
        . ($image !== '' ? ' data-share-image="' . e($image) . '"' : '')
        . ' aria-label="' . $safeLabel . '">'
        . '<i class="fa-solid fa-share-nodes"></i>'
        . '<span>' . $safeLabel . '</span>'
        . '</button>';
}

function renderCopyLinkButton(string $path, string $label = 'Salin Tautan', string $extraClass = ''): string {
    return '<button type="button" class="ah-share-btn ah-copy-btn ' . e($extraClass) . '"'
        . ' data-copy-path="' . e($path) . '" aria-label="' . e($label) . '" title="' . e($label) . '">'
        . '<i class="fa-regular fa-copy" aria-hidden="true"></i><span>' . e($label) . '</span></button>';
}
?>
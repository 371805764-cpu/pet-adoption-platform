<?php
// Carry only the directory filters through pet details and account forms.
function pet_filters(array $query): array
{
    $filters = [];
    $term = is_string($query['q'] ?? null) ? trim($query['q']) : '';
    if ($term !== '') $filters['q'] = $term;
    $category = filter_var($query['category'] ?? null, FILTER_VALIDATE_INT);
    if ($category > 0) $filters['category'] = $category;
    if (in_array($query['status'] ?? null, ['pending', 'adopted', 'all'], true)) {
        $filters['status'] = $query['status'];
    }
    return $filters;
}

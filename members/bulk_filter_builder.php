<?php
// members/bulk_filter_builder.php

function buildMembersWhereFromArray(array $get, array &$params, string &$types): string {
    $where = [];
    $params = [];
    $types  = "";

    // IMPORTANT: this matches your member_list.php logic (same keys)
    $filter_by      = $get['filter_by'] ?? '';
    $filter_value   = trim((string)($get['filter_value'] ?? ''));

    $birthday_month = (isset($get['birthday_month']) && $get['birthday_month'] !== '') ? (int)$get['birthday_month'] : '';

    $province       = trim((string)($get['province'] ?? ''));
    $city           = trim((string)($get['city'] ?? ''));
    $barangay       = trim((string)($get['barangay'] ?? ''));

    $civil_status   = trim((string)($get['civil_status'] ?? ''));
    $sex            = trim((string)($get['sex'] ?? ''));
    $status         = trim((string)($get['status'] ?? ''));

    $vicariate_filter = trim((string)($get['vicariate_filter'] ?? ''));

    // Status filter
    if ($status !== '') {
        $where[] = "m.status = ?";
        $types  .= "s";
        $params[] = $status;
    }

    if ($filter_by !== '') {

        if ($filter_by === 'birthday_month' && $birthday_month) {
            $where[] = "MONTH(m.birthday) = ?";
            $types  .= "i";
            $params[] = $birthday_month;
        }

        if ($filter_by === 'address') {
            if ($province !== '') {
                $where[] = "m.province = ?";
                $types  .= "s";
                $params[] = $province;
            }
            if ($city !== '') {
                $where[] = "m.city = ?";
                $types  .= "s";
                $params[] = $city;
            }
            if ($barangay !== '') {
                $where[] = "m.barangay = ?";
                $types  .= "s";
                $params[] = $barangay;
            }
        }

        if ($filter_by === 'civil_status' && $civil_status !== '') {
            $where[] = "m.civil_status = ?";
            $types  .= "s";
            $params[] = $civil_status;
        }

        if ($filter_by === 'sex' && $sex !== '') {
            $where[] = "m.sex = ?";
            $types  .= "s";
            $params[] = $sex;
        }

        if ($filter_by === 'member_type' && $filter_value !== '') {
            $where[] = "m.member_type = ?";
            $types  .= "s";
            $params[] = $filter_value;
        }

        if ($filter_by === 'vicariate' && $filter_value !== '') {
            $where[] = "m.vicariate = ?";
            $types  .= "s";
            $params[] = $filter_value;
        }

        if ($filter_by === 'parish') {
            if ($vicariate_filter !== '') {
                $where[] = "m.vicariate = ?";
                $types  .= "s";
                $params[] = $vicariate_filter;
            }
            if ($filter_value !== '') {
                $where[] = "m.parish = ?";
                $types  .= "s";
                $params[] = $filter_value;
            }
        }

        $textFields = [
            'last_name'   => 'm.last_name',
            'first_name'  => 'm.first_name',
            'middle_name' => 'm.middle_name',
            'email'       => 'm.email',
            'phone'       => 'm.phone',
            'nationality' => 'm.nationality',
        ];

        if (isset($textFields[$filter_by]) && $filter_value !== '') {
            $where[] = "{$textFields[$filter_by]} LIKE ?";
            $types  .= "s";
            $params[] = "%{$filter_value}%";
        }
    }

    return $where ? ("WHERE " . implode(" AND ", $where)) : "";
}

<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Online_food_pricing_model extends CI_Model
{
    public function filter_options(): array
    {
        return [
            'divisions' => $this->db->select('id, name')->from('mst_product_division')->where('is_active', 1)->order_by('name')->get()->result_array(),
            'classifications' => $this->db->select('id, name')->from('mst_product_classification')->where('is_active', 1)->order_by('name')->get()->result_array(),
            'categories' => $this->db->select('id, name, product_division_id')->from('mst_product_category')->where('is_active', 1)->order_by('name')->get()->result_array(),
        ];
    }

    public function products(array $filters): array
    {
        $q = trim((string)($filters['q'] ?? ''));
        $divisionId = max(0, (int)($filters['division_id'] ?? 0));
        $classificationId = max(0, (int)($filters['classification_id'] ?? 0));
        $categoryId = max(0, (int)($filters['category_id'] ?? 0));
        $visibility = strtoupper((string)($filters['visibility'] ?? 'ALL'));
        if (!in_array($visibility, ['ALL', 'ONLINE'], true)) $visibility = 'ALL';

        $base = function () use ($q, $divisionId, $classificationId, $categoryId, $visibility) {
            $this->db->reset_query();
            $db = $this->db->from('mst_product p')
                ->join('mst_product_division d', 'd.id = p.product_division_id', 'left')
                ->join('mst_product_classification cl', 'cl.id = p.classification_id', 'left')
                ->join('mst_product_category c', 'c.id = p.product_category_id', 'left')
                ->where('p.is_active', 1);
            if ($visibility === 'ONLINE' && $this->db->field_exists('show_online_food', 'mst_product')) $db->where('p.show_online_food', 1);
            if ($divisionId > 0) $db->where('p.product_division_id', $divisionId);
            if ($classificationId > 0) $db->where('p.classification_id', $classificationId);
            if ($categoryId > 0) $db->where('p.product_category_id', $categoryId);
            if ($q !== '') $db->group_start()->like('p.product_name', $q)->or_like('p.product_code', $q)->group_end();
            return $db;
        };

        $total = (int)$base()->count_all_results('', false);
        $select = [
            'p.id', 'p.product_code', 'p.product_name', 'p.selling_price', 'p.hpp_standard', 'p.hpp_live_cache',
            'p.product_division_id', 'p.default_operational_division_id', 'p.classification_id', 'p.product_category_id',
            'd.code AS product_division_code', 'd.name AS division_name', 'cl.name AS classification_name', 'c.name AS category_name',
        ];
        foreach (['online_food_price', 'hpp_dirty', 'variable_cost_mode', 'variable_cost_percent', 'show_online_food'] as $field) {
            if ($this->db->field_exists($field, 'mst_product')) $select[] = 'p.' . $field;
        }
        $query = $base()->select(implode(',', $select));
        foreach ([['sort_order', 'd'], ['sort_order', 'cl'], ['sort_order', 'c']] as [$field, $alias]) {
            $table = ['d' => 'mst_product_division', 'cl' => 'mst_product_classification', 'c' => 'mst_product_category'][$alias];
            if ($this->db->field_exists($field, $table)) $query->order_by($alias . '.' . $field, 'ASC');
            $query->order_by($alias . '.name', 'ASC');
        }
        $rows = $query->order_by('p.product_name', 'ASC')->get()->result_array();
        $packaging = $this->mapped_packaging(array_column($rows, 'id'));
        foreach ($rows as &$row) {
            $id = (int)$row['id'];
            $mode = strtoupper((string)($row['variable_cost_mode'] ?? 'DEFAULT'));
            $variablePercent = $mode === 'NONE' ? 0 : ($mode === 'CUSTOM' ? (float)($row['variable_cost_percent'] ?? 0) : $this->variable_cost_default());
            $row['variable_cost_percent_effective'] = max(0, $variablePercent);
            $row['hpp_live_base'] = 0.0;
            $row['hpp_live_total'] = 0.0;
            $row['hpp_live_source'] = 'Menunggu resolver HPP live';
            $row['packaging'] = $packaging[$id] ?? [];
            $row['hpp_dirty'] = (int)($row['hpp_dirty'] ?? 0);
        }
        unset($row);
        return ['rows' => $rows, 'total' => $total];
    }

    private function variable_cost_default(): float
    {
        if (!$this->db->table_exists('mst_variable_cost_default')) return 20.0;
        $row = $this->db->select('default_percent')->from('mst_variable_cost_default')->where('scope_code', 'PRODUCT')->where('is_active', 1)->limit(1)->get()->row_array();
        return (float)($row['default_percent'] ?? 20.0);
    }

    private function mapped_packaging(array $productIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $productIds)));
        $tables = ['mst_product_extra_map', 'mst_extra_group', 'mst_extra_group_item', 'mst_extra'];
        foreach ($tables as $table) if (!$this->db->table_exists($table)) return [];
        if (!$ids) return [];
        $rows = $this->db->select('m.product_id, e.id, e.extra_code, e.extra_name, e.selling_price, e.cost_amount')
            ->from('mst_product_extra_map m')->join('mst_extra_group g', 'g.id = m.extra_group_id AND g.is_active = 1')
            ->join('mst_extra_group_item gi', 'gi.extra_group_id = g.id')->join('mst_extra e', 'e.id = gi.extra_id AND e.is_active = 1')
            ->where_in('m.product_id', $ids)
            ->order_by("CASE WHEN REPLACE(REPLACE(LOWER(CONCAT(COALESCE(e.extra_name, ''), ' ', COALESCE(e.extra_code, ''))), '_', ' '), '-', ' ') LIKE '%cup ice take away%' THEN 0 ELSE 1 END", 'ASC', false)
            ->order_by('e.extra_name', 'ASC')->get()->result_array();
        $map = [];
        $seen = [];
        foreach ($rows as $row) {
            $label = strtolower((string)$row['extra_name'] . ' ' . (string)$row['extra_code']);
            if (!preg_match('/cup|paper|box|pack|kemas/', $label)) continue;
            $productId = (int)$row['product_id'];
            $extraId = (int)$row['id'];
            if (isset($seen[$productId][$extraId])) continue;
            $seen[$productId][$extraId] = true;
            $map[$productId][] = [
                'id' => $extraId, 'name' => (string)$row['extra_name'],
                'price' => (float)$row['selling_price'], 'cost' => (float)$row['cost_amount'],
            ];
        }
        return $map;
    }
}

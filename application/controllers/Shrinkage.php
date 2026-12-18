<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Shrinkage extends MY_Controller
{
    public function index(): void
    {
        $this->require_permission('inventory.shrinkage.index','view');
        $this->load->model('Shrinkage_report_model');
        $scope=$this->active_division_id();
        try {$filters=$this->Shrinkage_report_model->filters($this->input->get()?:[],$scope);}
        catch (InvalidArgumentException $e) {show_error($e->getMessage(),400);return;}
        $this->render('inventory/shrinkage',[
            'title'=>'Analisa Penyusutan','active_menu'=>'inventory.shrinkage','filters'=>$filters,
            'report'=>$this->Shrinkage_report_model->report($filters),
            'divisions'=>$this->Shrinkage_report_model->divisions($scope),'division_scope'=>$scope,
            'can_cost'=>$this->is_superadmin(),
        ]);
    }
}

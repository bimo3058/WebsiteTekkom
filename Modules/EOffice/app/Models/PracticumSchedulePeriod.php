<?php
namespace Modules\EOffice\Models;
use Illuminate\Database\Eloquent\{Model,Concerns\HasUuids};
class PracticumSchedulePeriod extends Model
{
    use HasUuids;
    protected $table='eo_prak_schedule_periods';
    protected $guarded=[];
    protected $casts=['starts_on'=>'date','ends_on'=>'date','version'=>'integer'];

    public function hasBookingUsage(): bool
    {
        $ids=Praktikum::withTrashed()->whereRaw('TRIM(tahun_ajaran) = ?',[trim($this->tahun_ajaran)])
            ->whereRaw('LOWER(TRIM(semester)) = ?',[mb_strtolower(trim($this->semester))])->pluck('id');
        return PracticumBookingRequest::where(function($query)use($ids){
            $query->where('period_id',$this->id);
            if($ids->isNotEmpty()){
                $query->orWhereHas('meetings',fn($meetings)=>$meetings->whereIn('praktikum_id',$ids));
                foreach($ids as $id)$query->orWhereJsonContains('plan->plans',[['praktikum_id'=>(string)$id]]);
            }
        })->exists();
    }
}

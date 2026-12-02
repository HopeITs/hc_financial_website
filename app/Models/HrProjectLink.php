<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A place of HC HR (a program in a city, at one center or at any center) linked by hand to the finance project whose
 * payroll its employees are on (finance request of 2026-12-02). Ids of program, city and center are HR's.
 *
 * @property int $id
 * @property int $hr_program_id
 * @property int $hr_city_id
 * @property int|null $hr_center_id
 * @property string $project_code
 * @property int|null $created_by
 */
class HrProjectLink extends Model
{
    protected $table = 'gl_hr_project_links';

    protected $fillable = ['hr_program_id', 'hr_city_id', 'hr_center_id', 'project_code', 'created_by'];

    protected function casts(): array
    {
        return [
            'hr_program_id' => 'integer',
            'hr_city_id' => 'integer',
            'hr_center_id' => 'integer',
            'created_by' => 'integer',
        ];
    }
}

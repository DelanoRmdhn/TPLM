<?php

namespace Database\Factories;

use App\Models\Assignment;
use App\Models\AssignmentComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Komentar pribadi yang ditulis siswa pemilik percakapan; pakai fromTeacher() untuk balasan guru.
 *
 * @extends Factory<AssignmentComment>
 */
class AssignmentCommentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'assignment_id' => Assignment::factory(),
            'student_id' => User::factory(),
            'author_id' => fn (array $attrs) => $attrs['student_id'],
            'body' => 'Bu, nomor 3 maksudnya bagaimana?',
        ];
    }

    public function fromTeacher(): static
    {
        return $this->state([
            'author_id' => fn (array $attrs) => Assignment::find($attrs['assignment_id'])->classroom->teacher_id,
            'body' => 'Kerjakan seperti contoh di halaman 12, ya.',
        ]);
    }
}

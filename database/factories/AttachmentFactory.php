<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attachment>
 */
final class AttachmentFactory extends Factory
{
    protected $model = Attachment::class;

    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'attachable_type' => Business::class,
            'attachable_id' => fn (array $attributes) => $attributes['business_id'],
            'uploaded_by' => null,
            'original_name' => 'document.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1024,
            'disk' => 'local',
            'path' => 'attachments/1/'.bin2hex(random_bytes(20)).'.pdf',
        ];
    }
}

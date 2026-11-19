<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreQuestionReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // « a-t-il répondu à cette question ? » se vérifie dans QuestionReports
    }

    public function rules(): array
    {
        return [
            'question_id' => ['required', 'integer', 'exists:questions,id'],
            'reason' => ['required', 'string', 'min:5', 'max:200'],
        ];
    }
}

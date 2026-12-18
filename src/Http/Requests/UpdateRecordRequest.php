<?php

namespace WebtopUs\Admin\Http\Requests;

use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\RecordAction;

class UpdateRecordRequest extends RecordRequest
{
    public function authorize(): bool
    {
        return $this->adminResource()->allows(RecordAction::Update, $this->adminRecord());
    }

    protected function context(): FieldContext
    {
        return FieldContext::Update;
    }
}

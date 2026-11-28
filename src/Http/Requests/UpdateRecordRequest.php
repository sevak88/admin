<?php

namespace Sevak88\Admin\Http\Requests;

use Sevak88\Admin\Fields\FieldContext;
use Sevak88\Admin\RecordAction;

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

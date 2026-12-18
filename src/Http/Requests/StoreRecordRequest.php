<?php

namespace WebtopUs\Admin\Http\Requests;

use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\RecordAction;

class StoreRecordRequest extends RecordRequest
{
    public function authorize(): bool
    {
        return $this->adminResource()->allows(RecordAction::Create);
    }

    protected function context(): FieldContext
    {
        return FieldContext::Create;
    }
}

<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines contain the default error messages used by
    | the validator class. Some of these rules have multiple versions such
    | as the size rules. Feel free to tweak each of these messages here.
    |
    */

    'accepted' => ':attribute måste accepteras.',
    'accepted_if' => ':attribute måste accepteras när :other är :value.',
    'active_url' => ':attribute måste vara en giltig webbadress.',
    'after' => ':attribute måste vara ett datum efter :date.',
    'after_or_equal' => ':attribute måste vara ett datum samma dag eller efter :date.',
    'alpha' => ':attribute får endast innehålla bokstäver.',
    'alpha_dash' => ':attribute får endast innehålla bokstäver, siffror, bindestreck och understreck.',
    'alpha_num' => ':attribute får endast innehålla bokstäver och siffror.',
    'any_of' => ':attribute är ogiltigt.',
    'array' => ':attribute måste vara en lista.',
    'ascii' => ':attribute får endast innehålla enbytes alfanumeriska tecken och symboler.',
    'before' => ':attribute måste vara ett datum före :date.',
    'before_or_equal' => ':attribute måste vara ett datum samma dag eller före :date.',
    'between' => [
        'array' => ':attribute måste innehålla mellan :min och :max objekt.',
        'file' => ':attribute måste vara mellan :min och :max kilobyte.',
        'numeric' => ':attribute måste vara mellan :min och :max.',
        'string' => ':attribute måste vara mellan :min och :max tecken.',
    ],
    'boolean' => ':attribute måste vara sant eller falskt.',
    'can' => ':attribute innehåller ett otillåtet värde.',
    'confirmed' => 'Bekräftelsen av :attribute stämmer inte.',
    'contains' => ':attribute saknar ett obligatoriskt värde.',
    'current_password' => 'Lösenordet är felaktigt.',
    'date' => ':attribute måste vara ett giltigt datum.',
    'date_equals' => ':attribute måste vara ett datum lika med :date.',
    'date_format' => ':attribute måste matcha formatet :format.',
    'decimal' => ':attribute måste ha :decimal decimaler.',
    'declined' => ':attribute måste avvisas.',
    'declined_if' => ':attribute måste avvisas när :other är :value.',
    'different' => ':attribute och :other måste vara olika.',
    'digits' => ':attribute måste vara :digits siffror.',
    'digits_between' => ':attribute måste vara mellan :min och :max siffror.',
    'dimensions' => ':attribute har ogiltiga bilddimensioner.',
    'distinct' => ':attribute har ett duplicerat värde.',
    'doesnt_contain' => ':attribute får inte innehålla något av följande: :values.',
    'doesnt_end_with' => ':attribute får inte sluta med något av följande: :values.',
    'doesnt_start_with' => ':attribute får inte börja med något av följande: :values.',
    'email' => ':attribute måste vara en giltig e-postadress.',
    'encoding' => ':attribute måste vara kodat i :encoding.',
    'ends_with' => ':attribute måste sluta med något av följande: :values.',
    'enum' => 'Det valda värdet för :attribute är ogiltigt.',
    'exists' => 'Det valda värdet för :attribute är ogiltigt.',
    'extensions' => ':attribute måste ha någon av följande filändelser: :values.',
    'file' => ':attribute måste vara en fil.',
    'filled' => ':attribute måste ha ett värde.',
    'gt' => [
        'array' => ':attribute måste innehålla fler än :value objekt.',
        'file' => ':attribute måste vara större än :value kilobyte.',
        'numeric' => ':attribute måste vara större än :value.',
        'string' => ':attribute måste vara längre än :value tecken.',
    ],
    'gte' => [
        'array' => ':attribute måste innehålla minst :value objekt.',
        'file' => ':attribute måste vara minst :value kilobyte.',
        'numeric' => ':attribute måste vara större än eller lika med :value.',
        'string' => ':attribute måste vara minst :value tecken.',
    ],
    'hex_color' => ':attribute måste vara en giltig hexadecimal färg.',
    'image' => ':attribute måste vara en bild.',
    'in' => 'Det valda värdet för :attribute är ogiltigt.',
    'in_array' => ':attribute måste finnas i :other.',
    'in_array_keys' => ':attribute måste innehålla minst en av följande nycklar: :values.',
    'integer' => ':attribute måste vara ett heltal.',
    'ip' => ':attribute måste vara en giltig IP-adress.',
    'ipv4' => ':attribute måste vara en giltig IPv4-adress.',
    'ipv6' => ':attribute måste vara en giltig IPv6-adress.',
    'json' => ':attribute måste vara en giltig JSON-sträng.',
    'list' => ':attribute måste vara en lista.',
    'lowercase' => ':attribute måste anges med små bokstäver.',
    'lt' => [
        'array' => ':attribute måste innehålla färre än :value objekt.',
        'file' => ':attribute måste vara mindre än :value kilobyte.',
        'numeric' => ':attribute måste vara mindre än :value.',
        'string' => ':attribute måste vara kortare än :value tecken.',
    ],
    'lte' => [
        'array' => ':attribute får inte innehålla fler än :value objekt.',
        'file' => ':attribute får inte vara större än :value kilobyte.',
        'numeric' => ':attribute måste vara mindre än eller lika med :value.',
        'string' => ':attribute får vara högst :value tecken.',
    ],
    'mac_address' => ':attribute måste vara en giltig MAC-adress.',
    'max' => [
        'array' => ':attribute får inte innehålla fler än :max objekt.',
        'file' => ':attribute får inte vara större än :max kilobyte.',
        'numeric' => ':attribute får inte vara större än :max.',
        'string' => ':attribute får vara högst :max tecken.',
    ],
    'max_digits' => ':attribute får inte ha fler än :max siffror.',
    'mimes' => ':attribute måste vara en fil av typen: :values.',
    'mimetypes' => ':attribute måste vara en fil av typen: :values.',
    'min' => [
        'array' => ':attribute måste innehålla minst :min objekt.',
        'file' => ':attribute måste vara minst :min kilobyte.',
        'numeric' => ':attribute måste vara minst :min.',
        'string' => ':attribute måste vara minst :min tecken.',
    ],
    'min_digits' => ':attribute måste ha minst :min siffror.',
    'missing' => ':attribute får inte finnas med.',
    'missing_if' => ':attribute får inte finnas med när :other är :value.',
    'missing_unless' => ':attribute får inte finnas med om inte :other är :value.',
    'missing_with' => ':attribute får inte finnas med när :values finns med.',
    'missing_with_all' => ':attribute får inte finnas med när :values finns med.',
    'multiple_of' => ':attribute måste vara en multipel av :value.',
    'not_in' => 'Det valda värdet för :attribute är ogiltigt.',
    'not_regex' => 'Formatet för :attribute är ogiltigt.',
    'numeric' => ':attribute måste vara ett tal.',
    'password' => [
        'letters' => ':attribute måste innehålla minst en bokstav.',
        'mixed' => ':attribute måste innehålla minst en stor och en liten bokstav.',
        'numbers' => ':attribute måste innehålla minst en siffra.',
        'symbols' => ':attribute måste innehålla minst ett specialtecken.',
        'uncompromised' => 'Det angivna :attribute har förekommit i en dataläcka. Välj ett annat :attribute.',
    ],
    'present' => ':attribute måste finnas med.',
    'present_if' => ':attribute måste finnas med när :other är :value.',
    'present_unless' => ':attribute måste finnas med om inte :other är :value.',
    'present_with' => ':attribute måste finnas med när :values finns med.',
    'present_with_all' => ':attribute måste finnas med när :values finns med.',
    'prohibited' => ':attribute är inte tillåtet.',
    'prohibited_if' => ':attribute är inte tillåtet när :other är :value.',
    'prohibited_if_accepted' => ':attribute är inte tillåtet när :other är accepterat.',
    'prohibited_if_declined' => ':attribute är inte tillåtet när :other är avvisat.',
    'prohibited_unless' => ':attribute är inte tillåtet om inte :other finns i :values.',
    'prohibits' => ':attribute hindrar :other från att finnas med.',
    'regex' => 'Formatet för :attribute är ogiltigt.',
    'required' => ':attribute är obligatoriskt.',
    'required_array_keys' => ':attribute måste innehålla värden för: :values.',
    'required_if' => ':attribute är obligatoriskt när :other är :value.',
    'required_if_accepted' => ':attribute är obligatoriskt när :other är accepterat.',
    'required_if_declined' => ':attribute är obligatoriskt när :other är avvisat.',
    'required_unless' => ':attribute är obligatoriskt om inte :other finns i :values.',
    'required_with' => ':attribute är obligatoriskt när :values finns med.',
    'required_with_all' => ':attribute är obligatoriskt när :values finns med.',
    'required_without' => ':attribute är obligatoriskt när :values saknas.',
    'required_without_all' => ':attribute är obligatoriskt när inget av :values finns med.',
    'same' => ':attribute måste stämma överens med :other.',
    'size' => [
        'array' => ':attribute måste innehålla :size objekt.',
        'file' => ':attribute måste vara :size kilobyte.',
        'numeric' => ':attribute måste vara :size.',
        'string' => ':attribute måste vara :size tecken.',
    ],
    'starts_with' => ':attribute måste börja med något av följande: :values.',
    'string' => ':attribute måste vara en textsträng.',
    'timezone' => ':attribute måste vara en giltig tidszon.',
    'unique' => ':attribute används redan.',
    'uploaded' => 'Det gick inte att ladda upp :attribute.',
    'uppercase' => ':attribute måste anges med stora bokstäver.',
    'url' => ':attribute måste vara en giltig webbadress.',
    'ulid' => ':attribute måste vara ett giltigt ULID.',
    'uuid' => ':attribute måste vara ett giltigt UUID.',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Here you may specify custom validation messages for attributes using the
    | convention "attribute.rule" to name the lines. This makes it quick to
    | specify a specific custom language line for a given attribute rule.
    |
    */

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'custom-message',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | The following language lines are used to swap our attribute placeholder
    | with something more reader friendly such as "E-Mail Address" instead
    | of "email". This simply helps us make our message more expressive.
    |
    */

    'attributes' => [],

];

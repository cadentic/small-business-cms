<?php

return [

    /*
    | Addresses that receive the "view / approve" links when someone registers.
    */
    'business_approver' => env('CMS_BUSINESS_APPROVER_EMAIL') ?: 'kanrar.pratim@gmail.com',

    'employee_approver' => env('CMS_EMPLOYEE_APPROVER_EMAIL') ?: 'support@ndedge.com',

    /*
    | Address that receives new and updated support tickets.
    */
    'support_email' => env('CMS_SUPPORT_EMAIL') ?: 'support@ndedges.com',

];

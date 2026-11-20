// Column definitions per report: [key, label, kind] where kind is peso | date | count | text.
export const REPORTS = {
  ai:{titleKey:'id',title:'AI Assistant usage',detail:[['id','Conversation'],['channel','Channel'],['started_at','Started','date'],['messages','Questions','count'],['actions','Actions','count']],sums:[['messages','Questions','count'],['actions','Actions','count']]},
  collections: {
    titleKey: 'receipt_number',
    title: 'Collections report',
    detail: [['payment_date', 'Date', 'date'], ['receipt_number', 'Receipt no.'], ['member', 'Member'], ['membership_number', 'Membership no.'], ['branch', 'Branch'], ['agent', 'Agent'],
      ['method', 'Method'], ['reference_number', 'Reference'], ['recorded_by', 'Recorded by'], ['amount', 'Amount', 'peso'], ['incentive', 'Incentive', 'peso'], ['remitted', 'Remitted']],
    sums: [['amount', 'Amount', 'peso'], ['incentive', 'Incentive', 'peso']],
  },
  remittances: {
    titleKey: 'reference_code',
    title: 'Remittances report',
    detail: [['submitted_at', 'Submitted', 'date'], ['level', 'Level'], ['reference_code', 'Reference'], ['remitted_by', 'Remitted by'], ['branch', 'Branch'], ['items', 'Items', 'count'],
      ['collected', 'Collected', 'peso'], ['incentive', 'Incentive', 'peso'], ['net', 'Net', 'peso'], ['method', 'Method'], ['status', 'Status'], ['decided_by', 'Decided by'],
      ['decided_at', 'Decided on', 'date'], ['rejection_reason', 'Rejection reason']],
    sums: [['net', 'Net', 'peso'], ['collected', 'Collected', 'peso']],
  },
  claims: {
    titleKey: 'reference',
    title: 'Claims & assistance report',
    detail: [['filed_at', 'Filed', 'date'], ['reference', 'Reference'], ['member', 'Member'], ['membership_number', 'Membership no.'], ['branch', 'Branch'], ['type', 'Type'],
      ['deceased_name', 'Deceased'], ['date_of_death', 'Date of death', 'date'], ['requested', 'Requested', 'peso'], ['approved', 'Approved', 'peso'], ['status_label', 'Status'],
      ['released_at', 'Released', 'date'], ['rejection_reason', 'Rejection reason']],
    sums: [['requested', 'Requested', 'peso'], ['approved', 'Approved', 'peso']],
  },
  members: {
    titleKey: 'member',
    title: 'Members & overdue report',
    detail: [['membership_number', 'Membership no.'], ['member', 'Member'], ['branch', 'Branch'], ['agent', 'Agent'], ['plan', 'Plan'], ['status', 'Status'],
      ['enrollment_date', 'Enrolled', 'date'], ['months_paid', 'Months paid'], ['overdue_months', 'Overdue months', 'count'], ['overdue_amount', 'Overdue amount', 'peso'],
      ['penalty', 'Penalty', 'peso'], ['activation_fee', 'Activation fee', 'peso'], ['balance', 'Balance', 'peso'], ['new_in_range', 'New in range']],
    groupCols: [['count', 'Members', 'count'], ['active', 'Active', 'count'], ['inactive', 'Inactive', 'count'], ['fully_paid', 'Fully paid', 'count'],
      ['with_overdue', 'With overdue', 'count'], ['overdue_amount', 'Overdue amount', 'peso'], ['new_enrollments', 'New enrollments', 'count']],
  },
};

export const groupColumns = (type, key) => [[key, key === 'remitted_by' ? 'Person' : key === 'level_status' ? 'Level · status' : key === 'status_label' ? 'Status' : key.replace('_', ' ').replace(/^./, (c) => c.toUpperCase())],
  ...(REPORTS[type].groupCols || [['count', 'Count', 'count'], ...REPORTS[type].sums])];

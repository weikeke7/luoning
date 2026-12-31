/**
 * 将搜索表单的日期数组转换成 Gin 列表接口使用的日期边界参数。
 */
export function withDateRange(params, field = 'created_at') {
  const query = { ...params }
  const range = query[field]
  if (Array.isArray(range)) {
    query.start_date = range[0]
    query.end_date = range[1]
  }
  delete query[field]
  return query
}

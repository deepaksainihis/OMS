class Product {
  const Product({
    required this.id,
    required this.name,
    required this.sku,
    required this.unit,
    required this.allowsDecimal,
    required this.sellingPrice,
    required this.stock,
    required this.lowStock,
    this.categoryName,
    this.taxName,
    this.barcodes = const [],
    this.imageUrl,
  });

  final int id;
  final String name;
  final String sku;
  final String unit;
  final bool allowsDecimal;
  final String sellingPrice;
  final String stock;
  final bool lowStock;
  final String? categoryName;
  final String? taxName;
  final List<String> barcodes;
  final String? imageUrl;

  double get stockValue => double.tryParse(stock) ?? 0;
  bool get inStock => stockValue > 0;

  factory Product.fromJson(Map<String, dynamic> json) => Product(
        id: json['id'] as int,
        name: json['name'] as String,
        sku: json['sku'] as String,
        unit: json['unit'] as String? ?? 'pcs',
        allowsDecimal: json['allows_decimal'] as bool? ?? false,
        sellingPrice: '${json['selling_price']}',
        stock: '${json['stock']}',
        lowStock: json['low_stock'] as bool? ?? false,
        categoryName: (json['category'] as Map?)?['name'] as String?,
        taxName: (json['tax'] as Map?)?['name'] as String?,
        barcodes: ((json['barcodes'] as List?) ?? const []).map((e) => '$e').toList(),
        imageUrl: json['image_url'] as String?,
      );
}
